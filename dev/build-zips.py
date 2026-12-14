"""Build the install ZIPs for wp-admin > Plugins > Add New > Upload Plugin.

Usage: python dev/build-zips.py

Writes dist/open-stall-<version>.zip and dist/agwp-demo-shop-<version>.zip. Each ZIP holds
one folder named after the plugin, as WordPress expects. Also writes dist/shop-around.zip
with the Shop Around site's files at the top level, to extract into a document root.
"""

import re
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DIST = ROOT / "dist"

PLUGINS = [
    (ROOT / "plugin" / "open-stall", "open-stall.php"),
    (ROOT / "demo-shop" / "agwp-demo-shop", "agwp-demo-shop.php"),
    (ROOT / "themes" / "agwp-shop", "style.css"),
    (ROOT / "themes" / "agwp-harbor", "style.css"),
    (ROOT / "themes" / "agwp-linen", "style.css"),
    (ROOT / "themes" / "agwp-north", "style.css"),
]


def version(main_file: Path) -> str:
    """Read the Version header of a plugin's main file."""
    match = re.search(r"^\s*\*?\s*Version:\s*(\S+)", main_file.read_text(encoding="utf-8"), re.M)
    if not match:
        raise SystemExit(f"No Version header in {main_file}")
    return match.group(1)


def build(folder: Path, main: str) -> Path:
    """Zip one plugin folder and return the ZIP's path."""
    slug = folder.name
    target = DIST / f"{slug}-{version(folder / main)}.zip"
    with zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as archive:
        for path in sorted(folder.rglob("*")):
            if path.is_file():
                archive.write(path, f"{slug}/{path.relative_to(folder).as_posix()}")
    return target


def build_site(folder: Path, name: str) -> Path:
    """Zip a static site's files at the top level and return the ZIP's path."""
    target = DIST / name
    with zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as archive:
        for path in sorted(folder.rglob("*")):
            if path.is_file():
                archive.write(path, path.relative_to(folder).as_posix())
    return target


def main() -> None:
    DIST.mkdir(exist_ok=True)
    targets = [build(folder, main_file) for folder, main_file in PLUGINS]
    targets.append(build_site(ROOT / "shopper", "shop-around.zip"))
    for target in targets:
        print(f"{target.relative_to(ROOT)}  {target.stat().st_size // 1024} KB")


if __name__ == "__main__":
    main()
