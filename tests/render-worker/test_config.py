import tempfile
import unittest
from pathlib import Path

import render_worker
from render_worker.config import ConfigurationError, WorkerSettings


class WorkerConfigurationTests(unittest.TestCase):
    def setUp(self):
        self.temporary_directory = tempfile.TemporaryDirectory()
        self.values = {
            "RENDER_WORKER_API_BASE": "http://web-internal/api.php",
            "RENDER_WORKER_API_TOKEN": "worker-token",
            "RENDER_WORKER_COMFY_BASE": "http://comfyui:8188",
            "RENDER_WORKER_STATE_DIR": str(Path(self.temporary_directory.name) / "state"),
            "RENDER_WORKER_WORKFLOW_DIR": str(Path(self.temporary_directory.name) / "workflows"),
        }

    def tearDown(self):
        self.temporary_directory.cleanup()

    def test_package_import_does_not_start_worker_loop(self):
        self.assertEqual("render_worker", render_worker.__name__)

    def test_valid_configuration_is_typed(self):
        settings = WorkerSettings.from_environment(self.values)

        self.assertEqual(3.0, settings.poll_interval)
        self.assertEqual(Path(self.values["RENDER_WORKER_STATE_DIR"]), settings.state_directory)

    def test_missing_required_setting_fails(self):
        values = dict(self.values)
        del values["RENDER_WORKER_API_TOKEN"]

        with self.assertRaises(ConfigurationError):
            WorkerSettings.from_environment(values)

    def test_malformed_and_boundary_values_fail(self):
        malformed = dict(self.values, RENDER_WORKER_POLL_SECONDS="fast")
        with self.assertRaises(ConfigurationError):
            WorkerSettings.from_environment(malformed)

        boundary = dict(self.values, RENDER_WORKER_LONGPOLL_SECONDS="0")
        with self.assertRaises(ConfigurationError):
            WorkerSettings.from_environment(boundary)


if __name__ == "__main__":
    unittest.main()
