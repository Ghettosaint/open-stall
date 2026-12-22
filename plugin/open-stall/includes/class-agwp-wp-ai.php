<?php
/**
 * Asks the AI provider that is connected in WordPress (Settings > Connectors).
 *
 * @package OpenStall
 */

defined( 'ABSPATH' ) || exit;

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Tools\DTO\FunctionCall;
use WordPress\AiClient\Tools\DTO\FunctionDeclaration;
use WordPress\AiClient\Tools\DTO\FunctionResponse;

/**
 * Turns the chat's OpenAI-format calls into calls to the AI Client that WordPress has since
 * 7.0, and its answers back. WordPress keeps the key and knows each provider's own format.
 */
class AGWP_WP_AI {

	/**
	 * What joins a tool call's id and its thought signature. Some models want the signature
	 * back with the call, and the chat returns only the id.
	 */
	const SIGNATURE_MARK = '~sig~';

	/**
	 * Tell whether this WordPress has the AI Client and allows AI.
	 *
	 * @return bool True when it does.
	 */
	public static function available() {
		return function_exists( 'wp_ai_client_prompt' ) && function_exists( 'wp_supports_ai' ) && wp_supports_ai();
	}

	/**
	 * Tell whether a provider is connected. Looks only at saved keys: asking the providers
	 * would slow every page down.
	 *
	 * @return bool True when at least one is.
	 */
	public static function ready() {
		return self::available() && array() !== self::providers();
	}

	/**
	 * Return the connected providers.
	 *
	 * @return string[] Their ids.
	 */
	private static function providers() {
		$registry  = AiClient::defaultRegistry();
		$connected = array();
		foreach ( $registry->getRegisteredProviderIds() as $id ) {
			if ( null !== $registry->getProviderRequestAuthentication( $id ) ) {
				$connected[] = $id;
			}
		}
		return $connected;
	}

	/**
	 * Ask the AI.
	 *
	 * @param array $body The OpenAI-format body: model, max_tokens, messages and tools.
	 * @return array|WP_Error The answer: model, text, tool_calls and finish_reason.
	 */
	public static function answer( $body ) {
		try {
			list( $provider, $model ) = self::model( $body['model'] );
			if ( null === $model ) {
				/* translators: %s: model name */
				return new WP_Error( 'open_stall_no_model', sprintf( __( 'No AI provider connected in WordPress has a model named "%s".', 'open-stall' ), $body['model'] ), array( 'status' => 404 ) );
			}
			list( $system, $messages ) = self::messages( $body['messages'], 'google' === $provider );

			$prompt = wp_ai_client_prompt( $messages )
				->using_model( $model )
				->using_max_tokens( $body['max_tokens'] )
				->using_request_options( RequestOptions::fromArray( array( RequestOptions::KEY_TIMEOUT => 120.0 ) ) );
			if ( '' !== $system ) {
				$prompt = $prompt->using_system_instruction( $system );
			}
			$tools = self::tools( isset( $body['tools'] ) ? $body['tools'] : array() );
			if ( $tools ) {
				$prompt = $prompt->using_function_declarations( ...$tools );
			}
			$result = $prompt->generate_text_result();
			return is_wp_error( $result ) ? $result : self::read( $result );
		} catch ( Throwable $e ) {
			return new WP_Error( 'open_stall_ai_failed', $e->getMessage(), array( 'status' => 400 ) );
		}
	}

	/**
	 * Find the owner's model at the connected providers. WordPress would fall back to another
	 * model when it does not know the name, and that one could cost far more.
	 *
	 * @param string $name The model's name.
	 * @return array The provider's id and the model, or two nulls when no provider has it.
	 */
	private static function model( $name ) {
		foreach ( self::providers() as $provider ) {
			try {
				return array( $provider, AiClient::defaultRegistry()->getProviderModel( $provider, $name ) );
			} catch ( Throwable $e ) {
				continue;
			}
		}
		return array( null, null );
	}

	/**
	 * Turn the chat's messages into WordPress's.
	 *
	 * The chat sends one message with all the tool calls of a turn, then one message per
	 * result. Google wants all the calls in one message and all the results in the next.
	 * OpenAI allows one call or result per message, so each call is followed by its result,
	 * and the others take that too.
	 *
	 * @param object[] $sent    The messages.
	 * @param bool     $grouped Whether to keep the calls of a turn together.
	 * @return array The system text and the list of messages.
	 */
	private static function messages( $sent, $grouped ) {
		$system   = array();
		$messages = array();
		$results  = array();
		foreach ( $sent as $message ) {
			if ( isset( $message->role, $message->tool_call_id ) && 'tool' === $message->role ) {
				$results[ $message->tool_call_id ] = self::text( isset( $message->content ) ? $message->content : '' );
			}
		}
		foreach ( $sent as $message ) {
			$role = isset( $message->role ) ? $message->role : '';
			$text = self::text( isset( $message->content ) ? $message->content : '' );
			if ( 'system' === $role || 'developer' === $role ) {
				$system[] = $text;
			} elseif ( 'user' === $role && '' !== $text ) {
				$messages[] = new Message( MessageRoleEnum::user(), array( new MessagePart( $text ) ) );
			} elseif ( 'assistant' === $role ) {
				if ( '' !== $text ) {
					$messages[] = new Message( MessageRoleEnum::model(), array( new MessagePart( $text ) ) );
				}
				$calls   = array();
				$answers = array();
				foreach ( isset( $message->tool_calls ) ? (array) $message->tool_calls : array() as $call ) {
					list( $id, $signature ) = self::split_id( $call->id );
					$arguments              = json_decode( $call->function->arguments, true );
					$result                 = isset( $results[ $call->id ] ) ? $results[ $call->id ] : '';
					$decoded                = json_decode( $result, true );
					$calls[]                = new MessagePart( new FunctionCall( $id, $call->function->name, $arguments ? $arguments : new stdClass() ), null, $signature );
					$answers[]              = new MessagePart( new FunctionResponse( $id, $call->function->name, is_array( $decoded ) ? $decoded : $result ) );
				}
				foreach ( $grouped ? array( $calls ) : array_chunk( $calls, 1 ) as $turn => $parts ) {
					if ( $parts ) {
						$messages[] = new Message( MessageRoleEnum::model(), $parts );
						$messages[] = new Message( MessageRoleEnum::user(), $grouped ? $answers : array( $answers[ $turn ] ) );
					}
				}
			}
		}
		return array( implode( "\n\n", array_filter( $system ) ), $messages );
	}

	/**
	 * Return a message's text. Its content is a string or a list of parts.
	 *
	 * @param mixed $content The content.
	 * @return string The text.
	 */
	private static function text( $content ) {
		if ( is_string( $content ) ) {
			return $content;
		}
		$text = '';
		foreach ( is_array( $content ) ? $content : array() as $part ) {
			$text .= isset( $part->text ) && is_string( $part->text ) ? $part->text : '';
		}
		return $text;
	}

	/**
	 * Turn the chat's tools into WordPress's.
	 *
	 * @param object[] $sent The tools.
	 * @return FunctionDeclaration[] The declarations.
	 */
	private static function tools( $sent ) {
		$tools = array();
		foreach ( $sent as $tool ) {
			$parameters = isset( $tool->function->parameters ) ? (array) self::plain( $tool->function->parameters ) : array();
			$tools[] = new FunctionDeclaration(
				$tool->function->name,
				isset( $tool->function->description ) ? $tool->function->description : '',
				$parameters ? $parameters : null
			);
		}
		return $tools;
	}

	/**
	 * Turn a tool's schema into arrays. An empty {} stays an object, or it would become [].
	 *
	 * @param mixed $value The schema or a part of it.
	 * @return mixed The value with arrays.
	 */
	private static function plain( $value ) {
		if ( is_object( $value ) ) {
			$fields = get_object_vars( $value );
			return $fields ? array_map( array( __CLASS__, 'plain' ), $fields ) : new stdClass();
		}
		return is_array( $value ) ? array_map( array( __CLASS__, 'plain' ), $value ) : $value;
	}

	/**
	 * Read WordPress's result.
	 *
	 * @param object $result The result.
	 * @return array The answer: model, text, tool_calls and finish_reason.
	 */
	private static function read( $result ) {
		$candidates = $result->getCandidates();
		$parts      = array();
		$text       = '';
		$calls      = array();
		// OpenAI's provider returns each tool call as a candidate of its own.
		foreach ( $candidates as $candidate ) {
			$parts = array_merge( $parts, $candidate->getMessage()->getParts() );
		}
		foreach ( $parts as $part ) {
			$call = $part->getFunctionCall();
			if ( $call ) {
				$id        = $call->getId() ? $call->getId() : 'call_' . wp_generate_password( 12, false );
				$signature = $part->getThoughtSignature();
				$arguments = (array) $call->getArgs();
				$calls[]   = array(
					'index'    => count( $calls ),
					'id'       => $signature ? $id . self::SIGNATURE_MARK . $signature : $id,
					'type'     => 'function',
					'function' => array(
						'name'      => $call->getName(),
						'arguments' => $arguments ? wp_json_encode( $arguments ) : '{}',
					),
				);
			} elseif ( null !== $part->getText() && $part->getChannel()->isContent() ) {
				$text .= $part->getText();
			}
		}
		return array(
			'model'         => $result->getModelMetadata()->getId(),
			'text'          => $text,
			'tool_calls'    => $calls,
			'finish_reason' => $calls ? 'tool_calls' : $candidates[0]->getFinishReason()->value,
		);
	}

	/**
	 * Split a tool call's id from its thought signature.
	 *
	 * @param string $id The id the chat sent back.
	 * @return array The id, and the signature or null.
	 */
	private static function split_id( $id ) {
		$parts = explode( self::SIGNATURE_MARK, (string) $id, 2 );
		return array( $parts[0], isset( $parts[1] ) ? $parts[1] : null );
	}

	/**
	 * Return an answer as an OpenAI-format completion.
	 *
	 * @param array  $answer The answer.
	 * @param string $key    "message", or "delta" for a stream.
	 * @return array The completion.
	 */
	public static function completion( $answer, $key = 'message' ) {
		$message = array(
			'role'    => 'assistant',
			'content' => $answer['text'],
		);
		if ( $answer['tool_calls'] ) {
			$message['tool_calls'] = $answer['tool_calls'];
		}
		return array(
			'model'   => $answer['model'],
			'choices' => array(
				array(
					'index'         => 0,
					$key            => $message,
					'finish_reason' => $answer['finish_reason'],
				),
			),
		);
	}

	/**
	 * Return an answer as an OpenAI-format event stream with one event.
	 *
	 * @param array $answer The answer.
	 * @return string The stream.
	 */
	public static function event_stream( $answer ) {
		return 'data: ' . wp_json_encode( self::completion( $answer, 'delta' ) ) . "\n\ndata: [DONE]\n\n";
	}
}
