"""Build the two source archives specified in the KV6025 brief."""
from pathlib import Path
from tempfile import TemporaryDirectory
from zipfile import ZIP_DEFLATED, ZipFile

root = Path(__file__).resolve().parents[1]
output = root / "submission"
output.mkdir(exist_ok=True)

# Include source directories explicitly so local credentials and dependencies stay private.
frontend = root / "frontend"
frontend_files = [
    frontend / name for name in (
        "index.html", "package.json", "package-lock.json", "vite.config.js",
        "eslint.config.js", ".prettierignore", ".prettierrc.json",
    )
]
for directory in ("src", "public"):
    frontend_files.extend(p for p in (frontend / directory).rglob("*") if p.is_file())
backend = root / "backend"
backend_files = [backend / "api" / name for name in (
    "index.php", ".htaccess", "config/config.example.php", "config/constants.php",
)]
backend_files.extend((backend / "api/src").glob("*.php"))

with TemporaryDirectory(dir=output) as temporary:
    for part, base, files in (("frontend", frontend, frontend_files),
                              ("backend", backend, backend_files)):
        path = Path(temporary) / f"Ink-{part}-source.zip"
        with ZipFile(path, "w", compression=ZIP_DEFLATED) as archive:
            for source in sorted(files):
                if source.name != ".DS_Store":
                    archive.write(source, source.relative_to(base))
        with ZipFile(path) as archive:
            if archive.testzip() is not None:
                raise RuntimeError(f"Archive validation failed for {part}")
            print(f"{path.name}: {len(archive.namelist())} verified files")
        path.replace(output / path.name)
