from __future__ import annotations

import os
import socket
import uuid
from dataclasses import dataclass
from pathlib import Path
from typing import Mapping, Optional
from urllib.parse import urlparse


class ConfigurationError(ValueError):
    """Raised when required worker configuration is missing or invalid."""


def _required(environment: Mapping[str, str], name: str) -> str:
    value = environment.get(name, "").strip()
    if not value:
        raise ConfigurationError(f"{name} is required.")
    return value


def _url(environment: Mapping[str, str], name: str) -> str:
    value = _required(environment, name)
    parsed = urlparse(value)
    if parsed.scheme not in {"http", "https"} or not parsed.netloc:
        raise ConfigurationError(f"{name} must be an absolute HTTP(S) URL.")
    return value.rstrip("/")


def _directory(environment: Mapping[str, str], name: str) -> Path:
    directory = Path(_required(environment, name)).expanduser()
    if not directory.is_absolute():
        raise ConfigurationError(f"{name} must be an absolute path.")
    return directory


def _positive_float(
    environment: Mapping[str, str],
    name: str,
    default: float,
    minimum: float,
    maximum: float,
) -> float:
    raw = environment.get(name, str(default)).strip()
    try:
        value = float(raw)
    except ValueError as error:
        raise ConfigurationError(f"{name} must be a number.") from error
    if not minimum <= value <= maximum:
        raise ConfigurationError(f"{name} must be between {minimum} and {maximum}.")
    return value


def _boolean(environment: Mapping[str, str], name: str, default: bool) -> bool:
    raw = environment.get(name, str(default).lower()).strip().lower()
    if raw in {"1", "true", "yes", "on"}:
        return True
    if raw in {"0", "false", "no", "off"}:
        return False
    raise ConfigurationError(f"{name} must be a boolean.")


@dataclass(frozen=True)
class WorkerSettings:
    api_base: str
    api_token: str
    comfy_base: str
    state_directory: Path
    workflow_directory: Path
    workflow_url: Optional[str]
    worker_id: str
    poll_interval: float
    longpoll_seconds: float
    stats_interval: float
    watchdog_seconds: float
    control_interval: float
    active_control_interval: float
    idle_control_interval: float
    start_command: str
    start_directory: str
    extra_args: str
    force_safe_start: bool

    @classmethod
    def from_environment(cls, environment: Optional[Mapping[str, str]] = None) -> "WorkerSettings":
        values = dict(os.environ if environment is None else environment)
        workflow_url = values.get("RENDER_WORKER_WORKFLOW_URL", "").strip()
        if workflow_url and workflow_url.lower() != "off":
            parsed = urlparse(workflow_url)
            if parsed.scheme not in {"http", "https"} or not parsed.netloc:
                raise ConfigurationError("RENDER_WORKER_WORKFLOW_URL must be an HTTP(S) URL or 'off'.")
        else:
            workflow_url = None

        worker_id = values.get("RENDER_WORKER_ID", "").strip()
        if not worker_id:
            worker_id = f"{socket.gethostname()}-{uuid.uuid4().hex[:6]}"

        return cls(
            api_base=_url(values, "RENDER_WORKER_API_BASE"),
            api_token=_required(values, "RENDER_WORKER_API_TOKEN"),
            comfy_base=_url(values, "RENDER_WORKER_COMFY_BASE"),
            state_directory=_directory(values, "RENDER_WORKER_STATE_DIR"),
            workflow_directory=_directory(values, "RENDER_WORKER_WORKFLOW_DIR"),
            workflow_url=workflow_url,
            worker_id=worker_id,
            poll_interval=_positive_float(values, "RENDER_WORKER_POLL_SECONDS", 3.0, 0.1, 3600.0),
            longpoll_seconds=_positive_float(values, "RENDER_WORKER_LONGPOLL_SECONDS", 25.0, 1.0, 3600.0),
            stats_interval=_positive_float(values, "RENDER_WORKER_STATS_SECONDS", 180.0, 1.0, 86400.0),
            watchdog_seconds=_positive_float(values, "RENDER_WORKER_WATCHDOG_SECONDS", 1200.0, 1.0, 86400.0),
            control_interval=_positive_float(values, "RENDER_WORKER_CONTROL_SECONDS", 30.0, 1.0, 3600.0),
            active_control_interval=_positive_float(values, "RENDER_WORKER_ACTIVE_CONTROL_SECONDS", 10.0, 1.0, 3600.0),
            idle_control_interval=_positive_float(values, "RENDER_WORKER_IDLE_CONTROL_SECONDS", 20.0, 1.0, 3600.0),
            start_command=values.get("RENDER_WORKER_COMFY_START_COMMAND", "").strip(),
            start_directory=values.get("RENDER_WORKER_COMFY_START_DIRECTORY", "").strip(),
            extra_args=values.get("RENDER_WORKER_COMFY_EXTRA_ARGS", "").strip(),
            force_safe_start=_boolean(values, "RENDER_WORKER_FORCE_SAFE_START", False),
        )

    def ensure_state_directory(self) -> None:
        self.state_directory.mkdir(parents=True, exist_ok=True)
        if not self.state_directory.is_dir():
            raise ConfigurationError(f"RENDER_WORKER_STATE_DIR is not a directory: {self.state_directory}")
