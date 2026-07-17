import json
import tempfile
import unittest
from pathlib import Path


REPOSITORY_ROOT = Path(__file__).resolve().parents[1]
PUBLIC_ENTRY_POINTS = {
    "admin.php",
    "api.php",
    "app.php",
    "comfy.php",
    "download_installer.php",
    "download_worker.php",
    "index.php",
    "install.php",
    "security.php",
}
PUBLIC_ASSET_SUFFIXES = {".css", ".gif", ".html", ".ico", ".jpeg", ".jpg", ".js", ".png", ".svg", ".webp", ".woff", ".woff2"}


def document_root_violations(document_root: Path) -> list[str]:
    violations = []
    for path in document_root.rglob("*"):
        if path.is_dir():
            continue
        relative = path.relative_to(document_root)
        if relative.name == ".htaccess":
            continue
        if relative.suffix == ".php" and relative.parent == Path(".") and relative.name in PUBLIC_ENTRY_POINTS:
            continue
        if relative.suffix.lower() in PUBLIC_ASSET_SUFFIXES:
            continue
        violations.append(str(relative))
    return violations


class RepositoryStructureTests(unittest.TestCase):
    def test_document_root_contains_only_public_files(self):
        self.assertEqual([], document_root_violations(REPOSITORY_ROOT / "www"))

    def test_misplaced_configuration_is_rejected(self):
        with tempfile.TemporaryDirectory() as directory:
            fixture = Path(directory)
            (fixture / "config.php").write_text("<?php", encoding="utf-8")

            self.assertEqual(["config.php"], document_root_violations(fixture))

    def test_target_boundaries_exist(self):
        for path in [
            "www",
            "web/src",
            "web/templates",
            "web/migrations",
            "render-worker/src/render_worker",
            "projects/definitions",
            "projects/workflows",
            "containers",
            "containers/app/entrypoints",
            "containers/web",
            "deploy",
            "deploy/lib",
            "deploy/quadlet",
            "tests",
            "tests/fixtures",
        ]:
            self.assertTrue((REPOSITORY_ROOT / path).is_dir(), f"Missing boundary: {path}")

    def test_project_and_workflow_json_is_valid(self):
        for path in sorted((REPOSITORY_ROOT / "projects").rglob("*.json")):
            with self.subTest(path=path):
                with path.open(encoding="utf-8") as handle:
                    json.load(handle)


if __name__ == "__main__":
    unittest.main()
