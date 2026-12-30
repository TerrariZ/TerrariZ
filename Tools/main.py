import os
import subprocess
import re
import json

from pathlib import Path


STEAM_PATH = Path(
    r"C:\Program Files (x86)\Steam\steamapps\common\Terraria\TerrariaServer.exe"
)

OUTPUT_PATH = Path(__file__).resolve().parent / "item_ids.json"

ITEM_ID_REGEX = (
    r'\bpublic\s+const\s+(?:short|ushort|int)\s+'
    r'([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(-?\d+)\s*;'
)


def find_terraria():

    if STEAM_PATH.is_file():
        print("[SUCCESS] Terraria binaries found.")
        return STEAM_PATH

    while True:
        entered_path = input(
            "Enter the Terraria directory or executable path: "
        ).strip().strip('"')

        path = Path(entered_path)

        if path.is_dir():
            path = path / "TerrariaServer.exe"

        if path.is_file():
            return path

        print("[ERROR] Invalid Terraria path.")


def main():

    path = find_terraria()

    print(f"[TERRARIA] {path}")
    print("[ILSPY] Reading item ID constants...")

    environment = os.environ.copy()
    environment["TERRARIA_BINARY"] = str(path)

    try:

        result = subprocess.run(
            [
                "powershell.exe",
                "-NoLogo",
                "-NonInteractive",
                "-Command",
                """
                [Console]::OutputEncoding = [System.Text.Encoding]::UTF8

                if (-not (Get-Command ilspycmd -ErrorAction SilentlyContinue)) {
                    Write-Error "Unable to locate ilspycmd."
                    exit 1
                }

                & ilspycmd -t Terraria.ID.ItemID $env:TERRARIA_BINARY

                exit $LASTEXITCODE
                """
            ],
            env=environment,
            capture_output=True,
            text=True,
            encoding="utf-8",
            errors="replace",
            check=True
        )

    except FileNotFoundError:

        print("[ERROR] Unable to locate PowerShell.")
        return

    except subprocess.CalledProcessError as error:

        print("[ERROR] ILSpy failed.")
        print(error.stderr or error.stdout)
        return

    print("[SUCCESS] ILSpy completed.")

    item_ids = {
        name: int(identifier)
        for name, identifier in re.findall(
            ITEM_ID_REGEX,
            result.stdout
        )
    }

    if not item_ids:

        print("[ERROR] No item IDs found.")
        return

    # Sort by item ID.
    item_ids = dict(
        sorted(item_ids.items(), key=lambda item: item[1])
    )

    print(f"[ITEMS] Found {len(item_ids)} constants.")
    print("[JSON] Saving item_ids.json...")

    with OUTPUT_PATH.open("w", encoding="utf-8") as file:

        json.dump(item_ids, file, indent=4)

    print("[SUCCESS] Item IDs saved.")
    print(f"[OUTPUT] {OUTPUT_PATH}")


if __name__ == "__main__":
    main()