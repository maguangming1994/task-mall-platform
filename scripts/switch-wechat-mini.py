#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""微信小程序参数一键切换脚本。

流程：
  1. 读取本地仓库（manifest.json、apps/api/.env）和线上后台（超管 API）的原有微信参数并列出；
  2. 逐项提示填写新值，输入内容即时写入草稿（.tmp/wechat-mini-switch/draft.json，可中断续填）；
  3. 运行 --apply 时一次性替换：线上后台配置（小程序 / 公众号 / 微信支付 / 订阅消息模板）
     以及本地 manifest.json、apps/api/.env，并执行连接测试。

用法：
  python scripts/switch-wechat-mini.py                 # 列出原值并逐项填写草稿
  python scripts/switch-wechat-mini.py --apply         # 一次性替换草稿中的全部参数
  python scripts/switch-wechat-mini.py --clear-draft   # 清空草稿
"""

from __future__ import annotations

import argparse
import getpass
import json
import os
import re
import shutil
import sys
import uuid
from datetime import datetime
from pathlib import Path
from urllib import error as urlerror
from urllib import parse as urlparse
from urllib import request as urlrequest

DEFAULT_BASE_URL = "https://rwsc.jxgxnxs.cn"
MANIFEST_RELATIVE = Path("apps/user-app/src/manifest.json")
LOCAL_ENV_RELATIVE = Path("apps/api/.env")
DRAFT_DIR_RELATIVE = Path(".tmp/wechat-mini-switch")
DRAFT_RELATIVE = DRAFT_DIR_RELATIVE / "draft.json"
LAST_APPLIED_RELATIVE = DRAFT_DIR_RELATIVE / "last-applied.json"
BACKUP_RELATIVE = DRAFT_DIR_RELATIVE / "backups"

CHANNEL_LABELS = {"wechat_mini": "小程序订阅", "wechat_oa": "公众号订阅"}
SECRET_ENV_KEY_RE = re.compile(r"(SECRET|TOKEN|AES_KEY|API_KEY|API_V3_KEY|PASSWORD)", re.I)
SECRET_ITEM_KEYS = {
    "mini_app_secret",
    "oa_app_secret",
    "oa_token",
    "oa_encoding_aes_key",
    "payment_api_key",
    "payment_api_v3_key",
}

# 逻辑参数与本地 .env 键的对应关系（本地 .env 中这些键随逻辑参数一起替换）。
LOCAL_ENV_MAP = {
    "mini_app_id": "WECHAT_MINI_APP_ID",
    "mini_app_secret": "WECHAT_MINI_APP_SECRET",
    "oa_app_id": "WECHAT_OA_APP_ID",
    "oa_app_secret": "WECHAT_OA_APP_SECRET",
    "oa_token": "WECHAT_OA_TOKEN",
    "oa_encoding_aes_key": "WECHAT_OA_ENCODING_AES_KEY",
    "payment_merchant_id": "WECHAT_PAYMENT_MERCHANT_ID",
    "payment_cert_serial": "WECHAT_PAYMENT_CERT_SERIAL",
    "payment_api_key": "WECHAT_PAYMENT_API_KEY",
    "payment_api_v3_key": "WECHAT_PAYMENT_API_V3_KEY",
    "payment_merchant_private_key_file": "WECHAT_PAYMENT_PRIVATE_KEY_PATH",
    "payment_platform_certificate_file": "WECHAT_PAYMENT_PLATFORM_CERT_PATH",
}

MINI_KEYS = {
    "mini_app_id",
    "mini_app_secret",
    "mini_driver",
    "mini_login_enabled",
    "mini_timeout_seconds",
}
OA_KEYS = {
    "oa_app_id",
    "oa_app_secret",
    "oa_token",
    "oa_encoding_aes_key",
    "oa_driver",
    "oa_login_enabled",
    "oa_timeout_seconds",
}
PAYMENT_SETTING_KEYS = {
    "payment_enabled",
    "payment_driver",
    "payment_api_version",
    "payment_merchant_id",
    "payment_cert_serial",
    "payment_notify_url",
    "payment_refund_notify_url",
    "payment_timeout_seconds",
}
PAYMENT_CREDENTIAL_KEYS = {
    "payment_api_key",
    "payment_api_v3_key",
    "payment_merchant_certificate_file",
    "payment_merchant_private_key_file",
    "payment_platform_certificate_file",
}


class ApiError(RuntimeError):
    def __init__(self, status: int, code: str, message: str, payload: dict | None = None):
        super().__init__(message)
        self.status = status
        self.code = code
        self.message = message
        self.payload = payload or {}


def now_iso() -> str:
    return datetime.now().astimezone().isoformat(timespec="seconds")


def mask_secret(value: object) -> str:
    text = "" if value is None else str(value)
    if text == "":
        return "(空)"
    if len(text) <= 4:
        return "****"
    return "****" + text[-4:]


def is_secret_env_key(key: str) -> bool:
    return bool(SECRET_ENV_KEY_RE.search(key))


def is_secret_item_key(key: str) -> bool:
    if key in SECRET_ITEM_KEYS:
        return True
    if key.startswith("local."):
        return is_secret_env_key(key[6:])
    return False


def parse_bool(value: object) -> bool:
    if isinstance(value, bool):
        return value
    return str(value).strip().lower() in ("true", "1", "yes", "on")


def display_value(key: str, value: object, secret: bool = False) -> str:
    text = "" if value is None else str(value)
    if text == "":
        return "(空)"
    if secret or is_secret_env_key(key):
        return mask_secret(text)
    return text


# ---------------------------------------------------------------------------
# 本地文件读写
# ---------------------------------------------------------------------------


def parse_env_file(path: Path) -> dict[str, str]:
    values: dict[str, str] = {}
    if not path.exists():
        return values
    for line in path.read_text(encoding="utf-8").splitlines():
        stripped = line.strip()
        if not stripped or stripped.startswith("#") or "=" not in line:
            continue
        key, _, value = line.partition("=")
        key = key.strip()
        if not re.match(r"^[A-Za-z_][A-Za-z0-9_]*$", key):
            continue
        value = value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in ("'", '"'):
            value = value[1:-1]
        values[key] = value
    return values


def format_env_value(value: str) -> str:
    if value == "":
        return ""
    if "$" in value:
        return "'" + value.replace("'", "\\'") + "'"
    if re.search(r"[\s#\"']", value):
        return '"' + value.replace("\\", "\\\\").replace('"', '\\"') + '"'
    return value


def write_text_atomic(path: Path, text: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    tmp = path.with_name(path.name + ".tmp-switch-" + uuid.uuid4().hex[:8])
    tmp.write_text(text, encoding="utf-8", newline="")
    os.replace(tmp, path)


def update_env_file(path: Path, updates: dict[str, str]) -> list[tuple[str, str, str]]:
    """按行替换或追加环境变量，保留注释与原有顺序。返回 (key, old, new) 列表。"""
    if not path.exists():
        text = ""
        newline = "\n"
    else:
        text = path.read_text(encoding="utf-8")
        newline = "\r\n" if "\r\n" in text else "\n"

    lines = text.splitlines()
    changes: list[tuple[str, str, str]] = []
    remaining = dict(updates)
    line_re = re.compile(r"^(\s*)([A-Za-z_][A-Za-z0-9_]*)(\s*=\s*)(.*)$")

    for index, line in enumerate(lines):
        match = line_re.match(line)
        if not match:
            continue
        key = match.group(2)
        if key not in remaining:
            continue
        old_raw = match.group(4).strip()
        old_value = old_raw
        if len(old_raw) >= 2 and old_raw[0] == old_raw[-1] and old_raw[0] in ("'", '"'):
            old_value = old_raw[1:-1]
        new_value = remaining.pop(key)
        lines[index] = f"{match.group(1)}{key}={format_env_value(new_value)}"
        changes.append((key, old_value, new_value))

    for key, new_value in remaining.items():
        lines.append(f"{key}={format_env_value(new_value)}")
        changes.append((key, "", new_value))

    output = newline.join(lines)
    if lines:
        output += newline
    write_text_atomic(path, output)
    return changes


def _mp_weixin_block_span(text: str) -> tuple[int, int]:
    match = re.search(r'"mp-weixin"\s*:\s*\{', text)
    if not match:
        raise RuntimeError("manifest.json 中未找到 mp-weixin 配置块。")
    start = match.end() - 1
    depth = 0
    for index in range(start, len(text)):
        char = text[index]
        if char == "{":
            depth += 1
        elif char == "}":
            depth -= 1
            if depth == 0:
                return start, index + 1
    raise RuntimeError("manifest.json 中 mp-weixin 配置块不完整。")


def get_manifest_appid(text: str) -> str:
    start, end = _mp_weixin_block_span(text)
    match = re.search(r'"appid"\s*:\s*"([^"]*)"', text[start:end])
    if not match:
        raise RuntimeError("manifest.json 的 mp-weixin 中未找到 appid。")
    return match.group(1)


def set_manifest_appid(text: str, new_appid: str) -> str:
    start, end = _mp_weixin_block_span(text)
    block = text[start:end]
    updated, count = re.subn(
        r'("appid"\s*:\s*")[^"]*(")',
        lambda m: m.group(1) + new_appid + m.group(2),
        block,
        count=1,
    )
    if count != 1:
        raise RuntimeError("manifest.json 的 mp-weixin 中未找到可替换的 appid。")
    return text[:start] + updated + text[end:]


def read_local_state(root: Path) -> dict:
    manifest_path = root / MANIFEST_RELATIVE
    env_path = root / LOCAL_ENV_RELATIVE
    manifest_text = manifest_path.read_text(encoding="utf-8") if manifest_path.exists() else ""
    manifest_appid = get_manifest_appid(manifest_text) if manifest_text else ""
    return {
        "root": root,
        "manifest_path": manifest_path,
        "env_path": env_path,
        "manifest_text": manifest_text,
        "manifest_appid": manifest_appid,
        "env": parse_env_file(env_path),
    }


# ---------------------------------------------------------------------------
# 线上后台 API
# ---------------------------------------------------------------------------


def encode_multipart(
    fields: dict[str, str],
    files: dict[str, tuple[str, bytes, str]],
) -> tuple[bytes, str]:
    boundary = "----TaskMallSwitch" + uuid.uuid4().hex
    parts: list[bytes] = []
    for name, value in fields.items():
        parts.append(f"--{boundary}\r\n".encode("utf-8"))
        parts.append(f'Content-Disposition: form-data; name="{name}"\r\n\r\n'.encode("utf-8"))
        parts.append(str(value).encode("utf-8"))
        parts.append(b"\r\n")
    for name, (filename, content, content_type) in files.items():
        safe_name = filename.replace('"', "").replace("\r", "").replace("\n", "")
        parts.append(f"--{boundary}\r\n".encode("utf-8"))
        parts.append(
            f'Content-Disposition: form-data; name="{name}"; filename="{safe_name}"\r\n'.encode("utf-8")
        )
        parts.append(f"Content-Type: {content_type}\r\n\r\n".encode("utf-8"))
        parts.append(content)
        parts.append(b"\r\n")
    parts.append(f"--{boundary}--\r\n".encode("utf-8"))
    return b"".join(parts), f"multipart/form-data; boundary={boundary}"


class AdminApi:
    def __init__(self, base_url: str, timeout: int = 30):
        root = base_url.rstrip("/")
        self.api_base = root if root.endswith("/api/v1") else root + "/api/v1"
        self.timeout = timeout
        self.token: str | None = None
        self.mfa_required = False

    def _request(
        self,
        method: str,
        path: str,
        *,
        json_body: dict | None = None,
        fields: dict[str, str] | None = None,
        files: dict[str, tuple[str, bytes, str]] | None = None,
        auth: bool = True,
    ) -> dict:
        url = self.api_base + path
        headers = {
            "Accept": "application/json",
            "User-Agent": "task-mall-switch-wechat-mini/1.0",
        }
        data: bytes | None = None
        if json_body is not None:
            data = json.dumps(json_body, ensure_ascii=False).encode("utf-8")
            headers["Content-Type"] = "application/json"
        elif fields is not None or files is not None:
            data, content_type = encode_multipart(fields or {}, files or {})
            headers["Content-Type"] = content_type
        if auth and self.token:
            headers["Authorization"] = "Bearer " + self.token

        request = urlrequest.Request(url, data=data, headers=headers, method=method)
        try:
            with urlrequest.urlopen(request, timeout=self.timeout) as response:
                status = response.status
                raw = response.read()
        except urlerror.HTTPError as exc:
            status = exc.code
            raw = exc.read()
        except urlerror.URLError as exc:
            raise ApiError(0, "NETWORK_ERROR", f"无法连接 {url}：{exc.reason}") from exc

        payload: dict = {}
        if raw:
            try:
                parsed = json.loads(raw.decode("utf-8"))
                payload = parsed if isinstance(parsed, dict) else {"data": parsed}
            except (UnicodeDecodeError, json.JSONDecodeError):
                payload = {"raw": raw.decode("utf-8", "replace")[:500]}

        code = payload.get("code")
        if status >= 400 or (code not in (None, "OK")):
            message = str(payload.get("message") or payload.get("raw") or f"HTTP {status}")
            if code == "ADMIN_PASSWORD_CHANGE_REQUIRED":
                message = "该后台账号首次登录需要先修改密码，请先在后台完成改密后再运行本脚本。"
            raise ApiError(status, str(code or f"HTTP_{status}"), message, payload)
        return payload.get("data", payload)

    def get(self, path: str) -> dict:
        return self._request("GET", path)

    def post(self, path: str, body: dict) -> dict:
        return self._request("POST", path, json_body=body)

    def put(self, path: str, body: dict) -> dict:
        return self._request("PUT", path, json_body=body)

    def post_multipart(self, path: str, fields: dict[str, str], files: dict[str, tuple[str, bytes, str]]) -> dict:
        return self._request("POST", path, fields=fields, files=files)


def prompt_secret(label: str) -> str:
    try:
        if not sys.stdin.isatty():
            return input(label)
        return getpass.getpass(label)
    except EOFError as exc:
        raise RuntimeError("输入已结束。") from exc


def admin_login(api: AdminApi) -> tuple[str, str]:
    print("\n请使用超级管理员账号登录线上后台（用于读取和更新微信配置，密码不回显）。")
    account = input("后台账号: ").strip()
    if not account:
        raise RuntimeError("账号不能为空。")
    password = prompt_secret("后台密码: ").strip()
    if not password:
        raise RuntimeError("密码不能为空。")

    data = api.post("/admin/auth/login", {"account": account, "password": password})
    if data.get("mfa_required"):
        code = prompt_secret("MFA 验证码或恢复码: ").strip()
        data = api.post(
            "/admin/auth/mfa/verify",
            {
                "challenge_id": data.get("challenge_id"),
                "challenge_token": data.get("challenge_token"),
                "code": code,
            },
        )
        api.mfa_required = True
    token = data.get("access_token")
    if not token:
        raise RuntimeError("登录响应缺少 access_token。")
    api.token = str(token)
    print("登录成功。")
    return account, password


def ensure_recent_verification(api: AdminApi, password: str) -> None:
    body: dict[str, str] = {"password": password}
    if api.mfa_required:
        body["mfa_code"] = prompt_secret("近期验证 MFA 验证码: ").strip()
    try:
        api.post("/admin/auth/verify", body)
    except ApiError as exc:
        if "mfa_code" not in body and exc.code in ("ADMIN_MFA_CODE_INVALID", "ADMIN_AUTH_MFA_REQUIRED", "ADMIN_RECENT_VERIFICATION_REQUIRED"):
            body["mfa_code"] = prompt_secret("近期验证 MFA 验证码: ").strip()
            api.post("/admin/auth/verify", body)
        else:
            raise
    print("近期验证通过，可执行高风险配置修改。")


def fetch_online_state(api: AdminApi) -> dict:
    wechat = api.get("/admin/wechat/settings") or {}
    payment = api.get("/admin/wechat-payment/settings") or {}
    templates_data = api.get("/admin/notification-templates") or {}
    templates = templates_data.get("items", []) if isinstance(templates_data, dict) else []
    try:
        rules_data = api.get("/admin/notification-rules") or {}
        rules = rules_data.get("items", []) if isinstance(rules_data, dict) else []
    except ApiError:
        rules = []
    return {
        "wechat": wechat,
        "payment": payment,
        "templates": templates if isinstance(templates, list) else [],
        "rules": rules if isinstance(rules, list) else [],
    }


# ---------------------------------------------------------------------------
# 草稿
# ---------------------------------------------------------------------------


def load_draft(path: Path) -> dict:
    if not path.exists():
        return {"version": 1, "values": {}}
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as exc:
        raise RuntimeError(f"草稿文件损坏：{path}（{exc}）。可运行 --clear-draft 后重填。") from exc
    if not isinstance(data, dict) or not isinstance(data.get("values"), dict):
        raise RuntimeError(f"草稿文件格式不正确：{path}。可运行 --clear-draft 后重填。")
    return data


def save_draft(path: Path, draft: dict, base_url: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    now = now_iso()
    draft["version"] = 1
    draft["base_url"] = base_url
    draft.setdefault("created_at", now)
    draft["updated_at"] = now
    tmp = path.with_name(path.name + ".tmp")
    tmp.write_text(json.dumps(draft, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    os.replace(tmp, path)
    try:
        os.chmod(path, 0o600)
    except OSError:
        pass


# ---------------------------------------------------------------------------
# 参数项定义与校验
# ---------------------------------------------------------------------------


def validate_value(item: dict, raw: str) -> str | None:
    kind = item.get("kind", "text")
    if kind == "appid":
        if not re.match(r"^wx[A-Za-z0-9]{6,62}$", raw):
            return "AppID 格式不正确：应以 wx 开头，仅含字母数字，长度 8-64。"
    elif kind == "secret":
        if any(char.isspace() for char in raw):
            return "不能包含空白字符。"
        if len(raw) > 1000:
            return "长度不能超过 1000。"
    elif kind == "bool":
        if raw.lower() not in ("true", "false"):
            return "请输入 true 或 false。"
    elif kind == "driver":
        if raw not in ("local", "wechat"):
            return "只能填 local 或 wechat。"
    elif kind == "api_version":
        if raw not in ("v2", "v3"):
            return "只能填 v2 或 v3。"
    elif kind == "int":
        try:
            number = int(raw)
        except ValueError:
            return "请输入整数。"
        if not (1 <= number <= 30):
            return "取值范围为 1 到 30。"
    elif kind == "url":
        parsed = urlparse.urlparse(raw)
        if parsed.scheme != "https" or not parsed.netloc:
            return "必须是有效的 https:// 地址。"
    elif kind == "alnum":
        if not re.match(r"^[A-Za-z0-9]+$", raw) or len(raw) > 128:
            return "只能包含字母和数字，最长 128 位。"
    elif kind == "key32":
        if len(raw) != 32:
            return "必须正好为 32 个字符。"
    elif kind == "file":
        file_path = Path(raw).expanduser()
        if not file_path.is_file():
            return f"文件不存在：{file_path}"
        if file_path.stat().st_size == 0:
            return "文件内容为空。"
        if file_path.stat().st_size > int(item.get("max_bytes", 16 * 1024 * 1024)):
            return "文件过大。"
        marker = item.get("pem_marker")
        if marker:
            content = file_path.read_bytes()
            if marker.encode("ascii") not in content:
                return f"文件内容不是有效的 PEM（缺少 {marker}）。"
    elif kind == "template_id":
        if any(char.isspace() for char in raw):
            return "模板 ID 不能包含空白字符。"
        if len(raw) > 160:
            return "模板 ID 最长 160 个字符。"
    elif kind == "text":
        if len(raw) > 2000:
            return "长度不能超过 2000。"
    return None


def build_items(local: dict, online: dict) -> list[dict]:
    mini = online["wechat"].get("mini") or {}
    oa = online["wechat"].get("official_account") or {}
    pay = online["payment"]
    env = local["env"]
    items: list[dict] = []

    def add(item: dict) -> None:
        item.setdefault("kind", "text")
        item.setdefault("secret", False)
        items.append(item)

    # ---- 小程序（核心） ----
    mini_secret_state = mini.get("app_secret") or {}
    add(
        {
            "key": "mini_app_id",
            "section": "小程序（核心）",
            "label": "小程序 AppID",
            "kind": "appid",
            "original": (
                f"manifest={local['manifest_appid'] or '(空)'}；"
                f"线上={mini.get('app_id') or '(空)'}（来源 {mini.get('app_id_source', '-')}）；"
                f"本地 env={env.get('WECHAT_MINI_APP_ID') or '(空)'}"
            ),
            "note": "将同时写入 manifest.json、线上后台小程序配置、本地 .env。",
        }
    )
    add(
        {
            "key": "mini_app_secret",
            "section": "小程序（核心）",
            "label": "小程序 AppSecret",
            "kind": "secret",
            "secret": True,
            "original": (
                f"线上={mini_secret_state.get('masked') or '(空)'}（来源 {mini_secret_state.get('source', '-')}）；"
                f"本地 env={display_value('WECHAT_MINI_APP_SECRET', env.get('WECHAT_MINI_APP_SECRET'))}"
            ),
            "note": "将写入线上后台加密凭据，并同步本地 .env。",
        }
    )
    add(
        {
            "key": "mini_driver",
            "section": "小程序（核心）",
            "label": "线上小程序运行模式 driver",
            "kind": "driver",
            "original": str(mini.get("driver", "")),
            "note": "可选值 local / wechat；回车保持原值。",
        }
    )
    add(
        {
            "key": "mini_login_enabled",
            "section": "小程序（核心）",
            "label": "线上小程序登录开关 login_enabled",
            "kind": "bool",
            "original": str(bool(mini.get("login_enabled", True))).lower(),
            "note": "可选值 true / false；回车保持原值。",
        }
    )
    add(
        {
            "key": "mini_timeout_seconds",
            "section": "小程序（核心）",
            "label": "线上小程序请求超时 timeout_seconds",
            "kind": "int",
            "original": str(mini.get("timeout_seconds", 5)),
            "note": "1-30 的整数；回车保持原值。",
        }
    )

    # ---- 公众号（可选） ----
    oa_secret_state = oa.get("app_secret") or {}
    oa_token_state = oa.get("token") or {}
    oa_aes_state = oa.get("encoding_aes_key") or {}
    add(
        {
            "key": "oa_app_id",
            "section": "公众号（可选，换小程序通常不变）",
            "optional": True,
            "label": "公众号 AppID",
            "kind": "appid",
            "original": (
                f"线上={oa.get('app_id') or '(空)'}（来源 {oa.get('app_id_source', '-')}）；"
                f"本地 env={env.get('WECHAT_OA_APP_ID') or '(空)'}"
            ),
            "note": "同时写入线上后台公众号配置和本地 .env。",
        }
    )
    add(
        {
            "key": "oa_app_secret",
            "section": "公众号（可选，换小程序通常不变）",
            "optional": True,
            "label": "公众号 AppSecret",
            "kind": "secret",
            "secret": True,
            "original": (
                f"线上={oa_secret_state.get('masked') or '(空)'}（来源 {oa_secret_state.get('source', '-')}）；"
                f"本地 env={display_value('WECHAT_OA_APP_SECRET', env.get('WECHAT_OA_APP_SECRET'))}"
            ),
            "note": "同时写入线上后台和本地 .env。",
        }
    )
    add(
        {
            "key": "oa_token",
            "section": "公众号（可选，换小程序通常不变）",
            "optional": True,
            "label": "公众号服务器 Token",
            "kind": "secret",
            "secret": True,
            "original": (
                f"线上={oa_token_state.get('masked') or '(空)'}（来源 {oa_token_state.get('source', '-')}）；"
                f"本地 env={display_value('WECHAT_OA_TOKEN', env.get('WECHAT_OA_TOKEN'))}"
            ),
            "note": "同时写入线上后台和本地 .env。",
        }
    )
    add(
        {
            "key": "oa_encoding_aes_key",
            "section": "公众号（可选，换小程序通常不变）",
            "optional": True,
            "label": "公众号 EncodingAESKey",
            "kind": "secret",
            "secret": True,
            "original": (
                f"线上={oa_aes_state.get('masked') or '(空)'}（来源 {oa_aes_state.get('source', '-')}）；"
                f"本地 env={display_value('WECHAT_OA_ENCODING_AES_KEY', env.get('WECHAT_OA_ENCODING_AES_KEY'))}"
            ),
            "note": "同时写入线上后台和本地 .env。",
        }
    )
    add(
        {
            "key": "oa_driver",
            "section": "公众号（可选，换小程序通常不变）",
            "optional": True,
            "label": "线上公众号运行模式 driver",
            "kind": "driver",
            "original": str(oa.get("driver", "")),
            "note": "可选值 local / wechat；回车保持原值。",
        }
    )
    add(
        {
            "key": "oa_login_enabled",
            "section": "公众号（可选，换小程序通常不变）",
            "optional": True,
            "label": "线上公众号登录开关 login_enabled",
            "kind": "bool",
            "original": str(bool(oa.get("login_enabled", True))).lower(),
            "note": "可选值 true / false；回车保持原值。",
        }
    )
    add(
        {
            "key": "oa_timeout_seconds",
            "section": "公众号（可选，换小程序通常不变）",
            "optional": True,
            "label": "线上公众号请求超时 timeout_seconds",
            "kind": "int",
            "original": str(oa.get("timeout_seconds", 5)),
            "note": "1-30 的整数；回车保持原值。",
        }
    )

    # ---- 微信支付（可选） ----
    pay_secret_fields = {
        "payment_api_key": ("api_key", "APIv2 密钥"),
        "payment_api_v3_key": ("api_v3_key", "APIv3 密钥"),
        "payment_merchant_certificate_file": ("merchant_certificate", "商户证书 PEM 文件"),
        "payment_merchant_private_key_file": ("merchant_private_key", "商户私钥 PEM 文件"),
        "payment_platform_certificate_file": ("platform_certificate", "平台证书 PEM 文件"),
    }
    pay_section = "微信支付（可选，换商户或证书才需要）"
    add(
        {
            "key": "payment_enabled",
            "section": pay_section,
            "optional": True,
            "label": "线上微信支付开关 enabled",
            "kind": "bool",
            "original": str(bool(pay.get("enabled", True))).lower(),
            "note": "可选值 true / false；回车保持原值。",
        }
    )
    add(
        {
            "key": "payment_driver",
            "section": pay_section,
            "optional": True,
            "label": "线上微信支付驱动 driver",
            "kind": "driver",
            "original": str(pay.get("driver", "")),
            "note": "可选值 local / wechat；回车保持原值。",
        }
    )
    add(
        {
            "key": "payment_api_version",
            "section": pay_section,
            "optional": True,
            "label": "线上微信支付接口版本 api_version",
            "kind": "api_version",
            "original": str(pay.get("api_version", "v3")),
            "note": "可选值 v2 / v3；回车保持原值。",
        }
    )
    add(
        {
            "key": "payment_merchant_id",
            "section": pay_section,
            "optional": True,
            "label": "微信支付商户号 merchant_id",
            "kind": "alnum",
            "original": f"线上={pay.get('merchant_id') or '(空)'}；本地 env={env.get('WECHAT_PAYMENT_MERCHANT_ID') or '(空)'}",
            "note": "同时写入线上后台和本地 .env。",
        }
    )
    add(
        {
            "key": "payment_cert_serial",
            "section": pay_section,
            "optional": True,
            "label": "商户证书序列号 merchant_certificate_serial",
            "kind": "alnum",
            "original": f"线上={pay.get('merchant_certificate_serial') or '(空)'}；本地 env={env.get('WECHAT_PAYMENT_CERT_SERIAL') or '(空)'}",
            "note": "同时写入线上后台和本地 .env。",
        }
    )
    add(
        {
            "key": "payment_notify_url",
            "section": pay_section,
            "optional": True,
            "label": "支付回调地址 notify_url",
            "kind": "url",
            "original": str(pay.get("notify_url") or "(空)"),
            "note": "必须是 https:// 地址；回车保持原值。",
        }
    )
    add(
        {
            "key": "payment_refund_notify_url",
            "section": pay_section,
            "optional": True,
            "label": "退款回调地址 refund_notify_url",
            "kind": "url",
            "original": str(pay.get("refund_notify_url") or "(空)"),
            "note": "必须是 https:// 地址；回车保持原值。",
        }
    )
    add(
        {
            "key": "payment_timeout_seconds",
            "section": pay_section,
            "optional": True,
            "label": "线上微信支付请求超时 timeout_seconds",
            "kind": "int",
            "original": str(pay.get("timeout_seconds", 8)),
            "note": "1-30 的整数；回车保持原值。",
        }
    )
    add(
        {
            "key": "payment_api_key",
            "section": pay_section,
            "optional": True,
            "label": "微信支付 APIv2 密钥 api_key（32 位）",
            "kind": "key32",
            "secret": True,
            "original": (
                f"线上={(pay.get('api_key') or {}).get('masked') or '(空)'}（来源 {(pay.get('api_key') or {}).get('source', '-')}）；"
                f"本地 env={display_value('WECHAT_PAYMENT_API_KEY', env.get('WECHAT_PAYMENT_API_KEY'))}"
            ),
            "note": "同时写入线上后台凭据和本地 .env。",
        }
    )
    add(
        {
            "key": "payment_api_v3_key",
            "section": pay_section,
            "optional": True,
            "label": "微信支付 APIv3 密钥 api_v3_key（32 位）",
            "kind": "key32",
            "secret": True,
            "original": (
                f"线上={(pay.get('api_v3_key') or {}).get('masked') or '(空)'}（来源 {(pay.get('api_v3_key') or {}).get('source', '-')}）；"
                f"本地 env={display_value('WECHAT_PAYMENT_API_V3_KEY', env.get('WECHAT_PAYMENT_API_V3_KEY'))}"
            ),
            "note": "同时写入线上后台凭据和本地 .env。",
        }
    )
    for key, (field, label) in (
        ("payment_merchant_certificate_file", ("merchant_certificate", "商户证书 PEM 文件路径")),
        ("payment_merchant_private_key_file", ("merchant_private_key", "商户私钥 PEM 文件路径")),
        ("payment_platform_certificate_file", ("platform_certificate", "平台证书 PEM 文件路径")),
    ):
        state = pay.get(field) or {}
        marker = "BEGIN CERTIFICATE" if field != "merchant_private_key" else "PRIVATE KEY"
        extra = ""
        if key == "payment_merchant_private_key_file":
            extra = f"；本地 env={env.get('WECHAT_PAYMENT_PRIVATE_KEY_PATH') or '(空)'}"
        elif key == "payment_platform_certificate_file":
            extra = f"；本地 env={env.get('WECHAT_PAYMENT_PLATFORM_CERT_PATH') or '(空)'}"
        add(
            {
                "key": key,
                "section": pay_section,
                "optional": True,
                "label": label,
                "kind": "file",
                "pem_marker": marker,
                "original": f"线上={(state.get('configured') and '已配置' or '未配置')}（来源 {state.get('source', '-')}）{extra}",
                "note": "填写本机 PEM 文件路径，应用时读取内容上传到线上后台。",
            }
        )

    # ---- 订阅消息模板 ID（线上） ----
    rules_by_scene = {str(rule.get("scene_code")): rule for rule in online.get("rules", [])}
    tpl_section = "订阅消息模板 ID（线上后台）"
    for template in online.get("templates", []):
        channel = str(template.get("channel") or "")
        if channel not in CHANNEL_LABELS:
            continue
        current = template.get("current_version") or {}
        if not current:
            continue
        scene_code = str(template.get("scene_code") or "")
        rule = rules_by_scene.get(scene_code, {})
        label = "/".join(
            part for part in (str(rule.get("domain_name") or ""), str(rule.get("name") or "")) if part
        )
        if not label:
            label = scene_code
        add(
            {
                "key": f"tpl.{channel}.{scene_code}",
                "section": tpl_section,
                "optional": True,
                "label": f"{CHANNEL_LABELS[channel]} · {label}（{scene_code}）",
                "kind": "template_id",
                "original": str(current.get("provider_template_id") or "(空)"),
                "note": "替换该场景当前已发布模板的微信模板 ID；回车保持原值。",
            }
        )

    # ---- 本地 .env 其余微信参数 ----
    mapped_env_keys = set(LOCAL_ENV_MAP.values())
    local_section = "本地 .env 其余微信参数（可选）"
    for env_key in sorted(key for key in env if key.startswith("WECHAT_") and key not in mapped_env_keys):
        secret = is_secret_env_key(env_key)
        add(
            {
                "key": f"local.{env_key}",
                "section": local_section,
                "optional": True,
                "label": f"本地 .env · {env_key}",
                "kind": "text",
                "secret": secret,
                "original": display_value(env_key, env.get(env_key), secret),
                "note": "仅修改本地 apps/api/.env；回车保持原值。",
            }
        )

    return items


# ---------------------------------------------------------------------------
# 打印原有参数
# ---------------------------------------------------------------------------


def print_original_params(local: dict, online: dict) -> None:
    line = "=" * 72
    print("\n" + line)
    print("原有微信参数")
    print(line)

    print("\n[本地仓库]")
    print(f"  {MANIFEST_RELATIVE}: mp-weixin.appid = {local['manifest_appid'] or '(空)'}")
    env = local["env"]
    wechat_env_keys = sorted(key for key in env if key.startswith("WECHAT_"))
    if wechat_env_keys:
        for key in wechat_env_keys:
            print(f"  {LOCAL_ENV_RELATIVE}: {key} = {display_value(key, env.get(key))}")
    else:
        print(f"  {LOCAL_ENV_RELATIVE}: 未找到 WECHAT_* 配置或文件不存在")

    wechat = online["wechat"]
    for provider_key, title in (("mini", "线上后台 · 小程序"), ("official_account", "线上后台 · 公众号")):
        data = wechat.get(provider_key) or {}
        print(f"\n[{title}]")
        print(f"  运行模式 driver = {data.get('driver', '(空)')}")
        print(f"  app_id = {data.get('app_id') or '(空)'}（来源 {data.get('app_id_source', '-')}）")
        for field, label in (("app_secret", "app_secret"), ("token", "token"), ("encoding_aes_key", "encoding_aes_key")):
            state = data.get(field) or {}
            if provider_key == "mini" and field != "app_secret":
                continue
            print(
                f"  {label} = {state.get('masked') or '(空)'}（configured={bool(state.get('configured'))}, 来源 {state.get('source', '-')}）"
            )
        print(f"  timeout_seconds = {data.get('timeout_seconds', '(空)')}")
        print(f"  login_enabled = {data.get('login_enabled', '(空)')}")
        print(f"  ready = {data.get('ready', '(空)')}")
        if data.get("last_tested_at"):
            print(f"  最近测试 = {data.get('last_tested_at')} / {data.get('last_test_status')} / {data.get('last_test_message')}")

    pay = online["payment"]
    print("\n[线上后台 · 微信支付]")
    print(f"  enabled = {pay.get('enabled')}")
    print(f"  driver = {pay.get('driver')}")
    print(f"  api_version = {pay.get('api_version')}")
    print(f"  merchant_id = {pay.get('merchant_id') or '(空)'}")
    print(f"  merchant_certificate_serial = {pay.get('merchant_certificate_serial') or '(空)'}")
    print(f"  notify_url = {pay.get('notify_url') or '(空)'}")
    print(f"  refund_notify_url = {pay.get('refund_notify_url') or '(空)'}")
    print(f"  timeout_seconds = {pay.get('timeout_seconds')}")
    for field in ("api_key", "api_v3_key", "merchant_certificate", "merchant_private_key", "platform_certificate"):
        state = pay.get(field) or {}
        masked = state.get("masked") or ("已配置" if state.get("configured") else "(空)")
        print(f"  {field} = {masked}（configured={bool(state.get('configured'))}, 来源 {state.get('source', '-')}）")
    print(f"  mini_app_id = {pay.get('mini_app_id') or '(空)'}（自动取自小程序配置）")
    print(f"  official_account_app_id = {pay.get('official_account_app_id') or '(空)'}")
    print(f"  ready = {pay.get('ready')}")

    print("\n[线上后台 · 订阅消息模板 ID]")
    rules_by_scene = {str(rule.get("scene_code")): rule for rule in online.get("rules", [])}
    template_rows = [
        template
        for template in online.get("templates", [])
        if str(template.get("channel") or "") in CHANNEL_LABELS and template.get("current_version")
    ]
    if not template_rows:
        print("  （未找到已配置的微信订阅消息模板）")
    for template in template_rows:
        channel = str(template.get("channel"))
        scene_code = str(template.get("scene_code"))
        current = template.get("current_version") or {}
        rule = rules_by_scene.get(scene_code, {})
        label = "/".join(part for part in (str(rule.get("domain_name") or ""), str(rule.get("name") or "")) if part)
        print(
            f"  {CHANNEL_LABELS[channel]} / {scene_code}"
            + (f"（{label}）" if label else "")
            + f" = {current.get('provider_template_id') or '(空)'}"
        )


# ---------------------------------------------------------------------------
# 交互填写草稿
# ---------------------------------------------------------------------------


def prompt_item(item: dict, draft: dict, draft_path: Path, base_url: str) -> str:
    """返回 set / keep / unset / quit / skip_section。"""
    key = item["key"]
    secret = bool(item.get("secret"))
    existing = draft["values"].get(key)

    print(f"\n--- {item['label']} ---")
    print(f"  原值: {item['original']}")
    if item.get("note"):
        print(f"  说明: {item['note']}")
    if existing is not None:
        print(f"  草稿: {display_value(key, existing, secret)}")

    while True:
        prompt = "  输入新值（回车保持不变；:q 保存退出，:skip 跳过本节，:unset 清除本项草稿，:help 帮助）: "
        raw = prompt_secret(prompt) if secret else input(prompt)
        raw = raw.strip()
        if raw == "":
            return "keep"
        if raw == ":q":
            return "quit"
        if raw == ":skip":
            return "skip_section"
        if raw == ":unset":
            draft["values"].pop(key, None)
            save_draft(draft_path, draft, base_url)
            print("  已清除本项草稿值。")
            return "unset"
        if raw == ":help":
            print("  命令：回车=保持原值；:q=保存并退出；:skip=跳过本节剩余项；:unset=清除本项草稿；:help=显示帮助。")
            continue
        error = validate_value(item, raw)
        if error:
            print(f"  输入无效：{error}")
            continue
        draft["values"][key] = raw
        save_draft(draft_path, draft, base_url)
        print(f"  已写入草稿：{display_value(key, raw, secret)}")
        return "set"


def run_wizard(items: list[dict], draft: dict, draft_path: Path, base_url: str) -> None:
    sections: dict[str, list[dict]] = {}
    for item in items:
        sections.setdefault(item["section"], []).append(item)

    quit_now = False
    for section, section_items in sections.items():
        optional = bool(section_items[0].get("optional"))
        print("\n" + "=" * 72)
        print(f"【{section}】共 {len(section_items)} 项")
        print("=" * 72)
        if optional:
            answer = input("是否填写本节？[y/N]: ").strip().lower()
            if answer not in ("y", "yes"):
                print("已跳过本节。")
                continue
        for item in section_items:
            result = prompt_item(item, draft, draft_path, base_url)
            if result == "quit":
                quit_now = True
                break
            if result == "skip_section":
                print("已跳过本节剩余项。")
                break
        if quit_now:
            break

    save_draft(draft_path, draft, base_url)
    values = draft["values"]
    print("\n" + "=" * 72)
    if values:
        print(f"草稿已保存：{draft_path}（共 {len(values)} 项）")
        print("注意：草稿包含新填写的明文密钥，已放在 .tmp/（不入 Git），请勿提交或分享。")
        print("确认无误后运行以下命令一次性替换：")
        print("  python scripts/switch-wechat-mini.py --apply")
    else:
        print("草稿为空，未记录任何新值。")
    print("=" * 72)


# ---------------------------------------------------------------------------
# 一次性替换
# ---------------------------------------------------------------------------


def backup_local_files(root: Path) -> Path:
    stamp = datetime.now().strftime("%Y%m%d-%H%M%S")
    backup_dir = root / BACKUP_RELATIVE / stamp
    for relative in (MANIFEST_RELATIVE, LOCAL_ENV_RELATIVE):
        source = root / relative
        if source.exists():
            target = backup_dir / relative
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(source, target)
    backup_dir.mkdir(parents=True, exist_ok=True)
    return backup_dir


def build_apply_plan(values: dict, local: dict, online: dict) -> list[str]:
    plan: list[str] = []
    mini = online["wechat"].get("mini") or {}
    oa = online["wechat"].get("official_account") or {}
    pay = online["payment"]
    env = local["env"]

    if "mini_app_id" in values:
        plan.append(
            f"[本地] {MANIFEST_RELATIVE} mp-weixin.appid: {local['manifest_appid'] or '(空)'} -> {values['mini_app_id']}"
        )
    for key, env_key in LOCAL_ENV_MAP.items():
        if key in values:
            secret = is_secret_env_key(env_key)
            plan.append(
                f"[本地] {env_key}: {display_value(env_key, env.get(env_key), secret)} -> "
                f"{display_value(env_key, values[key], secret)}"
            )
    for key, value in values.items():
        if key.startswith("local."):
            env_key = key[6:]
            secret = is_secret_env_key(env_key)
            plan.append(
                f"[本地] {env_key}: {display_value(env_key, env.get(env_key), secret)} -> "
                f"{display_value(env_key, value, secret)}"
            )

    for key in ("mini_app_id", "mini_app_secret", "mini_driver", "mini_login_enabled", "mini_timeout_seconds"):
        if key in values:
            if key == "mini_app_id":
                old, new = mini.get("app_id") or "(空)", values[key]
            elif key == "mini_app_secret":
                old = (mini.get("app_secret") or {}).get("masked") or "(空)"
                new = mask_secret(values[key])
            elif key == "mini_driver":
                old, new = mini.get("driver", "(空)"), values[key]
            elif key == "mini_login_enabled":
                old, new = mini.get("login_enabled"), values[key]
            else:
                old, new = mini.get("timeout_seconds"), values[key]
            plan.append(f"[线上小程序] {key}: {old} -> {new}")

    for key in ("oa_app_id", "oa_app_secret", "oa_token", "oa_encoding_aes_key", "oa_driver", "oa_login_enabled", "oa_timeout_seconds"):
        if key in values:
            if key == "oa_app_id":
                old, new = oa.get("app_id") or "(空)", values[key]
            elif key == "oa_app_secret":
                old = (oa.get("app_secret") or {}).get("masked") or "(空)"
                new = mask_secret(values[key])
            elif key == "oa_token":
                old = (oa.get("token") or {}).get("masked") or "(空)"
                new = mask_secret(values[key])
            elif key == "oa_encoding_aes_key":
                old = (oa.get("encoding_aes_key") or {}).get("masked") or "(空)"
                new = mask_secret(values[key])
            elif key == "oa_driver":
                old, new = oa.get("driver", "(空)"), values[key]
            elif key == "oa_login_enabled":
                old, new = oa.get("login_enabled"), values[key]
            else:
                old, new = oa.get("timeout_seconds"), values[key]
            plan.append(f"[线上公众号] {key}: {old} -> {new}")

    for key in sorted(PAYMENT_SETTING_KEYS | PAYMENT_CREDENTIAL_KEYS):
        if key not in values:
            continue
        value = values[key]
        if key == "payment_api_key":
            old = (pay.get("api_key") or {}).get("masked") or "(空)"
            new = mask_secret(value)
        elif key == "payment_api_v3_key":
            old = (pay.get("api_v3_key") or {}).get("masked") or "(空)"
            new = mask_secret(value)
        elif key == "payment_merchant_certificate_file":
            old = "已配置" if (pay.get("merchant_certificate") or {}).get("configured") else "(空)"
            new = f"文件 {value}"
        elif key == "payment_merchant_private_key_file":
            old = "已配置" if (pay.get("merchant_private_key") or {}).get("configured") else "(空)"
            new = f"文件 {value}"
        elif key == "payment_platform_certificate_file":
            old = "已配置" if (pay.get("platform_certificate") or {}).get("configured") else "(空)"
            new = f"文件 {value}"
        else:
            field = key.removeprefix("payment_")
            field = {"cert_serial": "merchant_certificate_serial"}.get(field, field)
            old = pay.get(field, "(空)")
            new = value
        plan.append(f"[线上微信支付] {key}: {old} -> {new}")

    templates = {
        (str(t.get("channel")), str(t.get("scene_code"))): t for t in online.get("templates", [])
    }
    for key, value in values.items():
        if not key.startswith("tpl."):
            continue
        parts = key.split(".", 2)
        if len(parts) != 3:
            continue
        _, channel, scene_code = parts
        template = templates.get((channel, scene_code))
        current = (template or {}).get("current_version") or {}
        old = current.get("provider_template_id") or "(空)"
        plan.append(f"[线上订阅模板] {channel}/{scene_code}: {old} -> {value}")

    body_keys = sorted(key for key in values if key.startswith(TEMPLATE_BODY_KEY_PREFIX))
    if body_keys:
        plan.append(f"[线上订阅模板正文] 将同步更新 {len(body_keys)} 个微信小程序场景的正文 JSON（与模板 ID 一并提交）")

    return plan


def read_pem_upload(file_path: str, field: str) -> tuple[str, bytes, str]:
    path = Path(file_path).expanduser()
    if not path.is_file():
        raise RuntimeError(f"证书/私钥文件不存在：{path}")
    content = path.read_bytes()
    suffix = path.suffix.lower()
    allowed = {
        "merchant_private_key": (".pem", ".key"),
        "merchant_certificate": (".pem", ".cer", ".crt"),
        "platform_certificate": (".pem", ".cer", ".crt"),
    }[field]
    filename = path.name
    if suffix not in allowed:
        filename = f"{field}.pem"
    content_type = "application/x-pem-file" if filename.lower().endswith(".pem") else "application/octet-stream"
    return filename, content, content_type


def apply_online(api: AdminApi, values: dict, online: dict, reason: str) -> list[str]:
    """按顺序应用线上配置，返回已完成的步骤说明；遇到错误抛出异常。"""
    done: list[str] = []
    wechat = online["wechat"]
    mini = wechat.get("mini") or {}
    oa = wechat.get("official_account") or {}
    pay = online["payment"]

    # 1. 小程序
    if any(key in values for key in MINI_KEYS):
        new_driver = values.get("mini_driver", mini.get("driver"))
        new_app_id = values.get("mini_app_id", mini.get("app_id") or "")
        new_timeout = int(values.get("mini_timeout_seconds", mini.get("timeout_seconds", 5)))
        new_login = parse_bool(values.get("mini_login_enabled", mini.get("login_enabled", True)))
        secret_changed = "mini_app_secret" in values
        changed = secret_changed or (
            new_driver != mini.get("driver")
            or new_app_id != (mini.get("app_id") or "")
            or new_timeout != int(mini.get("timeout_seconds", 5))
            or new_login != bool(mini.get("login_enabled", True))
        )
        if changed:
            payload = {
                "reason": reason,
                "driver": new_driver,
                "app_id": new_app_id,
                "timeout_seconds": new_timeout,
                "login_enabled": new_login,
            }
            if secret_changed:
                payload["app_secret"] = values["mini_app_secret"]
            api.put("/admin/wechat/settings/mini", payload)
            done.append("线上小程序配置已更新")
        else:
            done.append("线上小程序配置无变化，已跳过")

    # 2. 公众号
    if any(key in values for key in OA_KEYS):
        new_driver = values.get("oa_driver", oa.get("driver"))
        new_app_id = values.get("oa_app_id", oa.get("app_id") or "")
        new_timeout = int(values.get("oa_timeout_seconds", oa.get("timeout_seconds", 5)))
        new_login = parse_bool(values.get("oa_login_enabled", oa.get("login_enabled", True)))
        credentials = {}
        for key, field in (
            ("oa_app_secret", "app_secret"),
            ("oa_token", "token"),
            ("oa_encoding_aes_key", "encoding_aes_key"),
        ):
            if key in values:
                credentials[field] = values[key]
        changed = bool(credentials) or (
            new_driver != oa.get("driver")
            or new_app_id != (oa.get("app_id") or "")
            or new_timeout != int(oa.get("timeout_seconds", 5))
            or new_login != bool(oa.get("login_enabled", True))
        )
        if changed:
            payload = {
                "reason": reason,
                "driver": new_driver,
                "app_id": new_app_id,
                "timeout_seconds": new_timeout,
                "login_enabled": new_login,
                **credentials,
            }
            api.put("/admin/wechat/settings/official_account", payload)
            done.append("线上公众号配置已更新")
        else:
            done.append("线上公众号配置无变化，已跳过")

    # 3. 微信支付设置
    if any(key in values for key in PAYMENT_SETTING_KEYS):
        payload = {
            "reason": reason,
            "enabled": parse_bool(values.get("payment_enabled", pay.get("enabled", True))),
            "driver": values.get("payment_driver", pay.get("driver")),
            "api_version": values.get("payment_api_version", pay.get("api_version", "v3")),
            "merchant_id": values.get("payment_merchant_id", pay.get("merchant_id") or ""),
            "merchant_certificate_serial": values.get(
                "payment_cert_serial", pay.get("merchant_certificate_serial") or ""
            ),
            "notify_url": values.get("payment_notify_url", pay.get("notify_url") or ""),
            "refund_notify_url": values.get(
                "payment_refund_notify_url", pay.get("refund_notify_url") or ""
            ),
            "timeout_seconds": int(values.get("payment_timeout_seconds", pay.get("timeout_seconds", 8))),
        }
        current_payload = {
            "enabled": bool(pay.get("enabled", True)),
            "driver": pay.get("driver"),
            "api_version": pay.get("api_version", "v3"),
            "merchant_id": pay.get("merchant_id") or "",
            "merchant_certificate_serial": pay.get("merchant_certificate_serial") or "",
            "notify_url": pay.get("notify_url") or "",
            "refund_notify_url": pay.get("refund_notify_url") or "",
            "timeout_seconds": int(pay.get("timeout_seconds", 8)),
        }
        if payload != {**current_payload, "reason": reason}:
            api.put("/admin/wechat-payment/settings", payload)
            done.append("线上微信支付设置已更新")
        else:
            done.append("线上微信支付设置无变化，已跳过")

    # 4. 微信支付凭据与证书
    credential_fields: dict[str, str] = {}
    credential_files: dict[str, tuple[str, bytes, str]] = {}
    if "payment_api_key" in values:
        credential_fields["api_key"] = values["payment_api_key"]
    if "payment_api_v3_key" in values:
        credential_fields["api_v3_key"] = values["payment_api_v3_key"]
    for key, field in (
        ("payment_merchant_certificate_file", "merchant_certificate"),
        ("payment_merchant_private_key_file", "merchant_private_key"),
        ("payment_platform_certificate_file", "platform_certificate"),
    ):
        if key in values:
            credential_files[field] = read_pem_upload(values[key], field)
    if credential_fields or credential_files:
        fields = {"reason": reason, **credential_fields}
        api.post_multipart("/admin/wechat-payment/credentials", fields, credential_files)
        done.append("线上微信支付密钥/证书已更新")

    # 5. 订阅消息模板 ID / 正文
    templates = {
        (str(t.get("channel")), str(t.get("scene_code"))): t for t in online.get("templates", [])
    }
    template_targets: dict[tuple[str, str], dict[str, str]] = {}
    for key, value in values.items():
        if key.startswith("tpl."):
            parts = key.split(".", 2)
            if len(parts) != 3:
                raise RuntimeError(f"模板草稿键格式不正确：{key}")
            _, channel, scene_code = parts
            template_targets.setdefault((channel, scene_code), {})["template_id"] = value
        elif key.startswith(TEMPLATE_BODY_KEY_PREFIX):
            parts = key.split(".", 2)
            if len(parts) != 3:
                raise RuntimeError(f"模板正文草稿键格式不正确：{key}")
            _, channel, scene_code = parts
            template_targets.setdefault((channel, scene_code), {})["body"] = value
    template_updates = 0
    missing_templates: list[str] = []
    for (channel, scene_code), target in template_targets.items():
        template = templates.get((channel, scene_code))
        if not template:
            missing_templates.append(f"{channel}/{scene_code}")
            continue
        current = template.get("current_version") or {}
        if not current:
            raise RuntimeError(f"线上模板 {channel}/{scene_code} 没有已发布版本。")
        current_id = str(current.get("provider_template_id") or "")
        new_id = str(target.get("template_id", current_id))
        new_body = target.get("body", current.get("body"))
        if new_id == current_id and new_body == current.get("body"):
            continue
        api.post(
            "/admin/notification-templates",
            {
                "scene_code": scene_code,
                "channel": channel,
                "subject": current.get("subject"),
                "body": new_body,
                "allowed_variables": current.get("allowed_variables") or [],
                "provider_template_id": new_id,
                "publish": True,
            },
        )
        template_updates += 1
    if missing_templates:
        done.append("以下线上未配置的订阅模板已跳过：" + "、".join(sorted(missing_templates)))
    if template_updates:
        done.append(f"线上订阅消息模板已更新 {template_updates} 项（含正文同步）")

    return done


def apply_local(root: Path, values: dict, local: dict) -> list[str]:
    done: list[str] = []
    if "mini_app_id" in values:
        manifest_text = set_manifest_appid(local["manifest_text"], values["mini_app_id"])
        write_text_atomic(local["manifest_path"], manifest_text)
        done.append(f"本地 {MANIFEST_RELATIVE} 已更新")

    env_updates: dict[str, str] = {}
    for key, env_key in LOCAL_ENV_MAP.items():
        if key in values:
            env_updates[env_key] = values[key]
    for key, value in values.items():
        if key.startswith("local."):
            env_updates[key[6:]] = value
    if env_updates:
        changes = update_env_file(local["env_path"], env_updates)
        done.append(f"本地 {LOCAL_ENV_RELATIVE} 已更新 {len(changes)} 项")
    return done


def run_tests(api: AdminApi, values: dict, online: dict) -> dict[str, str]:
    results: dict[str, str] = {}
    if any(key in values for key in MINI_KEYS):
        try:
            data = api.post("/admin/wechat/settings/mini/test", {})
            results["mini"] = f"通过：{data.get('message', 'success')}"
        except ApiError as exc:
            results["mini"] = f"失败：{exc.message}"
    if any(key in values for key in OA_KEYS):
        try:
            data = api.post("/admin/wechat/settings/official_account/test", {})
            results["official_account"] = f"通过：{data.get('message', 'success')}"
        except ApiError as exc:
            results["official_account"] = f"失败：{exc.message}"
    if any(key in values for key in PAYMENT_SETTING_KEYS | PAYMENT_CREDENTIAL_KEYS):
        driver = values.get("payment_driver", online["payment"].get("driver"))
        if driver == "wechat":
            try:
                data = api.post("/admin/wechat-payment/settings/test", {})
                results["wechat_payment"] = f"通过：{data.get('message', 'success')}"
            except ApiError as exc:
                results["wechat_payment"] = f"失败：{exc.message}"
        else:
            results["wechat_payment"] = "跳过：支付驱动不是 wechat"
    return results


POST_APPLY_REMINDERS = [
    "服务器 infra/.env.preview 的 WECHAT_MINI_APP_ID / WECHAT_MINI_APP_SECRET 本次未修改；线上后台保存的配置优先级高于环境变量，如后续要同步服务器 env，请手动修改后重启 api/queue/scheduler/reverb。",
    "微信公众平台：为新小程序配置服务器域名（request/uploadFile/downloadFile）、业务域名、隐私协议与类目。",
    "旧小程序的 openid 不能在新小程序使用，用户需要在新小程序内重新登录绑定微信身份。",
    "微信支付商户平台：确认新 AppID 已在「AppID 授权管理」绑定；如换商户，核对回调地址与证书。",
    "重新构建并发布小程序：pnpm --dir apps/user-app build:mp-weixin，再执行 pnpm --dir apps/user-app publish:weixin；发布脚本会从 /app-config 读取后台保存的新 AppID。",
    "订阅消息模板 ID 需要在新小程序后台申请后填写；未配置模板的场景不会发送小程序订阅消息。",
]


def print_post_apply_reminders() -> None:
    print("\n后续仍需人工确认的事项：")
    for index, reminder in enumerate(POST_APPLY_REMINDERS, start=1):
        print(f"  {index}. {reminder}")


TEMPLATE_BODY_KEY_PREFIX = "tplbody.wechat_mini."
TEMPLATE_BODY_KEYWORD_RE = re.compile(
    r"^(thing|character_string|phrase|name|phone_number|amount|number|date|time|letter|symbol|car_number)\d+$"
)


def validate_template_body_value(value: str) -> str | None:
    try:
        data = json.loads(value)
    except json.JSONDecodeError:
        return "必须是合法的 JSON 对象。"
    if not isinstance(data, dict) or not data:
        return "必须是非空 JSON 对象。"
    for keyword, text in data.items():
        if not TEMPLATE_BODY_KEYWORD_RE.match(str(keyword)):
            return f"关键词 {keyword} 格式不正确。"
        if not isinstance(text, str):
            return f"关键词 {keyword} 的值必须是字符串。"
    return None


def validate_draft_values(values: dict, items_by_key: dict[str, dict]) -> tuple[dict[str, str], str | None]:
    """返回 (字段错误映射, 未知参数错误)。"""
    errors: dict[str, str] = {}
    for key, value in values.items():
        item = items_by_key.get(key)
        if item is None:
            if key.startswith(TEMPLATE_BODY_KEY_PREFIX):
                error = validate_template_body_value(str(value))
                if error:
                    errors[key] = error
                continue
            return {}, f"草稿包含未知参数：{key}（线上模板或配置可能已变化，请刷新页面）"
        error = validate_value(item, str(value))
        if error:
            errors[key] = error
    return errors, None


def execute_apply(root: Path, base_url: str, api: AdminApi, values: dict, reason: str) -> dict:
    """执行一次性替换，返回结构化结果（供命令行与网页版共用）。"""
    draft_path = root / DRAFT_RELATIVE
    local = read_local_state(root)
    online = fetch_online_state(api)
    items_by_key = {item["key"]: item for item in build_items(local, online)}
    errors, unknown_error = validate_draft_values(values, items_by_key)
    if unknown_error:
        return {"ok": False, "error": unknown_error, "plan": []}
    if errors:
        return {"ok": False, "error": "草稿校验失败：" + "；".join(f"{k}: {v}" for k, v in errors.items()), "errors": errors, "plan": []}

    plan = build_apply_plan(values, local, online)
    backup_dir = backup_local_files(root)
    try:
        done_online = apply_online(api, values, online, reason)
        done_local = apply_local(root, values, local)
    except (ApiError, RuntimeError, OSError) as exc:
        return {
            "ok": False,
            "error": str(exc),
            "plan": plan,
            "backup_dir": str(backup_dir),
        }

    tests = run_tests(api, values, online)
    applied_summary = {
        "applied_at": now_iso(),
        "base_url": base_url,
        "reason": reason,
        "backup_dir": str(backup_dir),
        "changes": [
            {
                "key": key,
                "value": display_value(key, value, is_secret_item_key(key)),
            }
            for key, value in values.items()
        ],
        "tests": tests,
    }
    summary_path = root / LAST_APPLIED_RELATIVE
    summary_path.parent.mkdir(parents=True, exist_ok=True)
    summary_path.write_text(json.dumps(applied_summary, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

    test_failed = any(result.startswith("失败") for result in tests.values())
    draft_deleted = False
    if not test_failed:
        draft_path.unlink(missing_ok=True)
        draft_deleted = True
    return {
        "ok": True,
        "plan": plan,
        "done_online": done_online,
        "done_local": done_local,
        "tests": tests,
        "backup_dir": str(backup_dir),
        "summary_path": str(summary_path),
        "draft_deleted": draft_deleted,
        "test_failed": test_failed,
    }


def cmd_apply(root: Path, base_url: str) -> int:
    draft_path = root / DRAFT_RELATIVE
    draft = load_draft(draft_path)
    values: dict = draft.get("values", {})
    if not values:
        print(f"草稿为空：{draft_path}\n请先运行 python scripts/switch-wechat-mini.py 填写新值。")
        return 1

    local = read_local_state(root)
    if not local["manifest_path"].exists():
        print(f"未找到 {local['manifest_path']}，请确认 --root 指向项目根目录。")
        return 1

    api = AdminApi(base_url)
    try:
        _, password = admin_login(api)
        ensure_recent_verification(api, password)
        online = fetch_online_state(api)
    except (ApiError, RuntimeError) as exc:
        print(f"登录或读取线上配置失败：{exc}")
        return 1

    items_by_key = {item["key"]: item for item in build_items(local, online)}
    errors, unknown_error = validate_draft_values(values, items_by_key)
    if unknown_error:
        print(unknown_error)
        return 1
    if errors:
        for key, error in errors.items():
            print(f"草稿参数 {key} 校验失败：{error}")
        return 1

    plan = build_apply_plan(values, local, online)
    print("\n" + "=" * 72)
    print(f"即将一次性替换以下 {len(plan)} 项参数（线上：{base_url}）")
    print("=" * 72)
    for line in plan:
        print("  " + line)

    confirm = input("\n确认执行？输入 APPLY 继续，其他任意内容取消: ").strip()
    if confirm != "APPLY":
        print("已取消，草稿保留。")
        return 0

    reason = input("本次操作原因（写入后台审计日志，至少 4 个字）: ").strip()
    if len(reason) < 4:
        reason = f"切换微信小程序配置（{now_iso()}）"
        print(f"原因过短，使用默认原因：{reason}")

    result = execute_apply(root, base_url, api, values, reason)
    if not result.get("ok"):
        print(f"\n[失败] 替换中断：{result.get('error')}")
        print("草稿已保留，修复问题后可重新运行 --apply；本地备份见上方路径。")
        return 1

    print(f"\n本地文件已备份到：{result['backup_dir']}")
    for line in result["done_online"]:
        print(f"  [OK] {line}")
    for line in result["done_local"]:
        print(f"  [OK] {line}")
    print("\n连接测试：")
    for name, text in result["tests"].items():
        print(f"  {name}: {text}")
    if result["test_failed"]:
        print(f"\n替换已完成，但连接测试存在失败项，草稿保留：{draft_path}")
        print("修正后可直接重新运行 --apply（已生效的项会自动跳过或幂等覆盖），或运行 --clear-draft 清空草稿。")
    else:
        print(f"\n替换完成，草稿已删除；执行摘要已保存到：{result['summary_path']}")
    print_post_apply_reminders()
    return 0 if not result["test_failed"] else 2


# ---------------------------------------------------------------------------
# 主入口
# ---------------------------------------------------------------------------


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="微信小程序参数一键切换脚本（列出原值 -> 逐项填写草稿 -> 一次性替换）")
    parser.add_argument("--apply", action="store_true", help="一次性替换草稿中的全部参数")
    parser.add_argument("--clear-draft", action="store_true", help="删除已保存的草稿")
    parser.add_argument("--root", default=None, help="项目根目录（默认脚本所在仓库根目录）")
    parser.add_argument(
        "--base-url",
        default=os.environ.get("TASK_MALL_BASE_URL", DEFAULT_BASE_URL),
        help=f"线上站点地址（默认 {DEFAULT_BASE_URL}）",
    )
    args = parser.parse_args(argv)

    root = Path(args.root).resolve() if args.root else Path(__file__).resolve().parent.parent
    base_url = str(args.base_url).rstrip("/")
    draft_path = root / DRAFT_RELATIVE

    if args.clear_draft:
        if draft_path.exists():
            draft_path.unlink()
            print(f"已删除草稿：{draft_path}")
        else:
            print(f"草稿不存在：{draft_path}")
        return 0

    if args.apply:
        return cmd_apply(root, base_url)

    local = read_local_state(root)
    if not local["manifest_path"].exists():
        print(f"未找到 {local['manifest_path']}，请确认 --root 指向项目根目录。")
        return 1

    api = AdminApi(base_url)
    try:
        _, _ = admin_login(api)
        online = fetch_online_state(api)
    except (ApiError, RuntimeError) as exc:
        print(f"登录或读取线上配置失败：{exc}")
        return 1

    draft = load_draft(draft_path)
    print_original_params(local, online)

    if draft["values"]:
        print(f"\n发现已有草稿：{draft_path}（已填 {len(draft['values'])} 项，更新于 {draft.get('updated_at', '-')}）")
        print("继续填写时，直接回车保留草稿中的值；输入 :unset 可清除当前项草稿。")

    items = build_items(local, online)
    run_wizard(items, draft, draft_path, base_url)
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except KeyboardInterrupt:
        print("\n已中断，草稿在每次输入时已自动保存。")
        sys.exit(130)
    except EOFError:
        print("\n输入已结束，草稿在每次输入时已自动保存。")
        sys.exit(130)
    except RuntimeError as exc:
        print(f"错误：{exc}")
        sys.exit(1)
