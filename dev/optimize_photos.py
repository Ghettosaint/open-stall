"""Turn the large PNG photos from Codex into small WebP files for the shops.

Usage: python dev/optimize_photos.py

Reads demo-shop/agwp-demo-shop/photos/<shop>/<name>.png, moves each PNG to
dev/photos-original/ (kept out of Git and the ZIPs), and writes:
- product photos as photos/<shop>/<slug>.webp, 1000 x 1250, for the Demo Shop helper;
- each shop's hero as themes/<theme>/assets/images/hero.webp, 1920 wide;
- one product photo per shop as themes/<theme>/assets/images/story.webp.
"""

import shutil
from pathlib import Path

from PIL import Image, ImageOps

ROOT = Path(__file__).resolve().parent.parent
PHOTOS = ROOT / "demo-shop" / "agwp-demo-shop" / "photos"
ORIGINALS = ROOT / "dev" / "photos-original"
THEMES = {"harbor": "agwp-harbor", "linen-clay": "agwp-linen", "north-loom": "agwp-north"}
STORY = {
    "harbor": "linen-bath-towel-sage",
    "linen-clay": "speckled-stoneware-mug-300-ml",
    "north-loom": "wool-throw-grey",
}


def save_webp(source: Path, target: Path, size: tuple[int, int], quality: int) -> None:
    """Crop to the size's shape, resize and save as WebP."""
    with Image.open(source) as image:
        fitted = ImageOps.fit(image.convert("RGB"), size, Image.LANCZOS, centering=(0.5, 0.5))
        target.parent.mkdir(parents=True, exist_ok=True)
        fitted.save(target, "WEBP", quality=quality, method=6)


def main() -> None:
    for png in sorted(PHOTOS.glob("*/*.png")):
        shop, name = png.parent.name, png.stem
        original = ORIGINALS / shop / png.name
        original.parent.mkdir(parents=True, exist_ok=True)
        shutil.move(str(png), original)
        print(f"moved  {png.relative_to(ROOT)}")

    for original in sorted(ORIGINALS.glob("*/*.png")):
        shop, name = original.parent.name, original.stem
        theme = ROOT / "themes" / THEMES[shop] / "assets" / "images"
        if name == "hero":
            target = theme / "hero.webp"
            save_webp(original, target, (1920, 1080), 78)
            save_webp(original, theme / "hero-960.webp", (960, 540), 76)
        else:
            target = PHOTOS / shop / f"{name}.webp"
            save_webp(original, target, (1000, 1250), 80)
            if STORY[shop] == name:
                save_webp(original, theme / "story.webp", (1000, 1250), 80)
        print(f"wrote  {target.relative_to(ROOT)}  {target.stat().st_size // 1024} KB")


if __name__ == "__main__":
    main()
