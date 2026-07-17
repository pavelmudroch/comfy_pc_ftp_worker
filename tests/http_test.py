import os
import socket
import subprocess
import time
import unittest
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import urlopen


REPOSITORY_ROOT = Path(__file__).resolve().parents[1]


class PublicHttpTests(unittest.TestCase):
    def setUp(self):
        with socket.socket() as socket_handle:
            socket_handle.bind(("127.0.0.1", 0))
            self.port = socket_handle.getsockname()[1]

        self.process = subprocess.Popen(
            ["php", "-S", f"127.0.0.1:{self.port}", "-t", str(REPOSITORY_ROOT / "www")],
            cwd=REPOSITORY_ROOT,
            env=os.environ.copy(),
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
        )
        for _ in range(50):
            try:
                with urlopen(f"http://127.0.0.1:{self.port}/", timeout=0.1) as response:
                    if response.status == 200:
                        return
            except OSError:
                time.sleep(0.05)
        self.fail("PHP HTTP server did not start.")

    def tearDown(self):
        self.process.terminate()
        try:
            self.process.wait(timeout=5)
        except subprocess.TimeoutExpired:
            self.process.kill()
            self.process.wait(timeout=5)

    def test_public_landing_page_and_api_entry_point(self):
        with urlopen(f"http://127.0.0.1:{self.port}/", timeout=5) as response:
            self.assertIn(b"ComfyW", response.read())

        with self.assertRaises(HTTPError) as error:
            urlopen(f"http://127.0.0.1:{self.port}/api.php?action=unknown", timeout=5)
        self.assertEqual(503, error.exception.code)
        self.assertIn(b'"code":"database_not_ready"', error.exception.read())


if __name__ == "__main__":
    unittest.main()
