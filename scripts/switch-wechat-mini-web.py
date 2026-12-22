#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""微信小程序参数切换 - 本地网页版。

启动后在浏览器填写新参数、保存草稿、预览并一次性替换本地仓库与线上后台配置。
仅监听 127.0.0.1，复用 switch-wechat-mini.py 的读写与替换逻辑。

用法：
  python scripts/switch-wechat-mini-web.py
  python scripts/switch-wechat-mini-web.py --port 8765 --no-browser
"""

from __future__ import annotations

import argparse
import importlib.util
import json
import os
import secrets
import sys
import threading
import webbrowser
from http import cookies
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

SCRIPT_DIR = Path(__file__).resolve().parent
CORE_PATH = SCRIPT_DIR / "switch-wechat-mini.py"
HTML_PATH = SCRIPT_DIR / "switch-wechat-mini-web.html"

_spec = importlib.util.spec_from_file_location("switch_wechat_mini_core", CORE_PATH)
core = importlib.util.module_from_spec(_spec)
assert _spec and _spec.loader
_spec.loader.exec_module(core)

ROOT = SCRIPT_DIR.parent
BASE_URL = core.DEFAULT_BASE_URL
SESSIONS: dict[str, dict] = {}
SESSIONS_LOCK = threading.Lock()


def original_payload(local: dict, online: dict) -> list[dict]:
    groups: list[dict] = []

    local_rows = [["manifest.json mp-weixin.appid", local["manifest_appid"] or "(空)"]]
    env = local["env"]
    for key in sorted(k for k in env if k.startswith("WECHAT_")):
        local_rows.append([key, core.display_value(key, env.get(key))])
    if len(local_rows) == 1:
        local_rows.append(["本地 .env", "未找到 WECHAT_* 配置"])
    groups.append({"title": "本地仓库", "rows": local_rows})

    for provider_key, title in (("mini", "线上后台 · 小程序"), ("official_account", "线上后台 · 公众号")):
        data = online["wechat"].get(provider_key) or {}
        rows = [
            ["运行模式 driver", str(data.get("driver", "(空)"))],
            ["app_id", f"{data.get('app_id') or '(空)'}（来源 {data.get('app_id_source', '-')}）"],
        ]
        for field, label in (("app_secret", "app_secret"), ("token", "token"), ("encoding_aes_key", "encoding_aes_key")):
            if provider_key == "mini" and field != "app_secret":
                continue
            state = data.get(field) or {}
            rows.append(
                [
                    label,
                    f"{state.get('masked') or '(空)'}（configured={bool(state.get('configured'))}, 来源 {state.get('source', '-')}）",
                ]
            )
        rows.extend(
            [
                ["timeout_seconds", str(data.get("timeout_seconds", "(空)"))],
                ["login_enabled", str(data.get("login_enabled", "(空)"))],
                ["ready", str(data.get("ready", "(空)"))],
            ]
        )
        if data.get("last_tested_at"):
            rows.append(
                [
                    "最近测试",
                    f"{data.get('last_tested_at')} / {data.get('last_test_status')} / {data.get('last_test_message')}",
                ]
            )
        groups.append({"title": title, "rows": rows})

    pay = online["payment"]
    pay_rows = [
        ["enabled", str(pay.get("enabled"))],
        ["driver", str(pay.get("driver"))],
        ["api_version", str(pay.get("api_version"))],
        ["merchant_id", str(pay.get("merchant_id") or "(空)")],
        ["merchant_certificate_serial", str(pay.get("merchant_certificate_serial") or "(空)")],
        ["notify_url", str(pay.get("notify_url") or "(空)")],
        ["refund_notify_url", str(pay.get("refund_notify_url") or "(空)")],
        ["timeout_seconds", str(pay.get("timeout_seconds"))],
    ]
    for field in ("api_key", "api_v3_key", "merchant_certificate", "merchant_private_key", "platform_certificate"):
        state = pay.get(field) or {}
        masked = state.get("masked") or ("已配置" if state.get("configured") else "(空)")
        pay_rows.append(
            [field, f"{masked}（configured={bool(state.get('configured'))}, 来源 {state.get('source', '-')}）"]
        )
    pay_rows.extend(
        [
            ["mini_app_id", str(pay.get("mini_app_id") or "(空)（自动取自小程序配置）")],
            ["official_account_app_id", str(pay.get("official_account_app_id") or "(空)")],
            ["ready", str(pay.get("ready"))],
        ]
    )
    groups.append({"title": "线上后台 · 微信支付", "rows": pay_rows})

    rules_by_scene = {str(rule.get("scene_code")): rule for rule in online.get("rules", [])}
    tpl_rows = []
    for template in online.get("templates", []):
        channel = str(template.get("channel") or "")
        if channel not in core.CHANNEL_LABELS:
            continue
        current = template.get("current_version") or {}
        if not current:
            continue
        scene_code = str(template.get("scene_code") or "")
        rule = rules_by_scene.get(scene_code, {})
        label = "/".join(
            part for part in (str(rule.get("domain_name") or ""), str(rule.get("name") or "")) if part
        )
        tpl_rows.append(
            [
                f"{core.CHANNEL_LABELS[channel]} / {scene_code}" + (f"（{label}）" if label else ""),
                str(current.get("provider_template_id") or "(空)"),
            ]
        )
    if not tpl_rows:
        tpl_rows.append(["（无）", "未找到已配置的微信订阅消息模板"])
    groups.append({"title": "线上后台 · 订阅消息模板 ID", "rows": tpl_rows})
    return groups


def state_payload(session: dict) -> dict:
    local = core.read_local_state(ROOT)
    online = core.fetch_online_state(session["api"])
    items = core.build_items(local, online)
    session["items"] = items
    draft = core.load_draft(ROOT / core.DRAFT_RELATIVE)
    values = draft.get("values", {})

    sections = []
    seen: set[str] = set()
    for item in items:
        name = item["section"]
        if name not in seen:
            seen.add(name)
            sections.append(
                {
                    "name": name,
                    "optional": bool(item.get("optional")),
                    "count": sum(1 for candidate in items if candidate["section"] == name),
                }
            )
    payload_items = [
        {
            "key": item["key"],
            "section": item["section"],
            "label": item["label"],
            "optional": bool(item.get("optional")),
            "secret": bool(item.get("secret")),
            "kind": item.get("kind", "text"),
            "original": item["original"],
            "note": item.get("note", ""),
            "draft": values.get(item["key"], ""),
        }
        for item in items
    ]
    return {
        "account": session.get("account", ""),
        "base_url": BASE_URL,
        "root": str(ROOT),
        "original": original_payload(local, online),
        "items": payload_items,
        "sections": sections,
        "draft_count": len(values),
        "draft_updated_at": draft.get("updated_at"),
    }


class Handler(BaseHTTPRequestHandler):
    server_version = "SwitchWechatMiniWeb/1.0"

    def log_message(self, fmt, *args):
        pass

    def _send(self, status: int, body, extra_headers: dict[str, str] | None = None) -> None:
        if isinstance(body, (dict, list)):
            data = json.dumps(body, ensure_ascii=False).encode("utf-8")
            content_type = "application/json; charset=utf-8"
        elif isinstance(body, str):
            data = body.encode("utf-8")
            content_type = "text/html; charset=utf-8"
        else:
            data = body
            content_type = "application/octet-stream"
        self.send_response(status)
        self.send_header("Content-Type", content_type)
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Cache-Control", "no-store")
        for key, value in (extra_headers or {}).items():
            self.send_header(key, value)
        self.end_headers()
        self.wfile.write(data)

    def _session_id(self) -> str | None:
        raw = self.headers.get("Cookie")
        if not raw:
            return None
        jar = cookies.SimpleCookie()
        try:
            jar.load(raw)
        except cookies.CookieError:
            return None
        morsel = jar.get("switch_sid")
        return morsel.value if morsel else None

    def _get_session(self) -> tuple[str | None, dict | None]:
        sid = self._session_id()
        if not sid:
            return None, None
        with SESSIONS_LOCK:
            return sid, SESSIONS.get(sid)

    def _json_body(self) -> dict:
        length = int(self.headers.get("Content-Length") or 0)
        if not length:
            return {}
        try:
            parsed = json.loads(self.rfile.read(length).decode("utf-8"))
        except (UnicodeDecodeError, json.JSONDecodeError):
            return {}
        return parsed if isinstance(parsed, dict) else {}

    def _require_session(self) -> dict | None:
        _, session = self._get_session()
        if not session or not session.get("api"):
            self._send(401, {"ok": False, "error": "请先登录线上后台。"})
            return None
        return session

    def _handle_api_error(self, exc: core.ApiError) -> None:
        if exc.status in (401, 403):
            self._send(401, {"ok": False, "error": "登录已过期，请重新登录。"})
        else:
            self._send(502, {"ok": False, "error": exc.message})

    # ---- GET ----

    def do_GET(self):
        path = self.path.split("?", 1)[0]
        if path in ("/", "/index.html"):
            try:
                html = HTML_PATH.read_text(encoding="utf-8")
            except OSError as exc:
                self._send(500, f"读取页面失败：{exc}")
                return
            self._send(200, html)
            return
        if path == "/favicon.ico":
            self._send(204, b"")
            return
        if path == "/api/state":
            session = self._require_session()
            if not session:
                return
            try:
                payload = state_payload(session)
            except core.ApiError as exc:
                self._handle_api_error(exc)
                return
            except RuntimeError as exc:
                self._send(500, {"ok": False, "error": str(exc)})
                return
            self._send(200, {"ok": True, **payload})
            return
        self._send(404, {"ok": False, "error": "not found"})

    # ---- POST ----

    def do_POST(self):
        path = self.path.split("?", 1)[0]
        body = self._json_body()
        if path == "/api/login":
            self._handle_login(body)
            return
        if path == "/api/logout":
            self._handle_logout()
            return
        session = self._require_session()
        if not session:
            return
        if path == "/api/draft":
            self._handle_save_draft(session, body)
            return
        if path == "/api/clear-draft":
            self._handle_clear_draft(session)
            return
        if path == "/api/plan":
            self._handle_plan(session)
            return
        if path == "/api/apply":
            self._handle_apply(session, body)
            return
        self._send(404, {"ok": False, "error": "not found"})

    def _handle_login(self, body: dict) -> None:
        challenge_id = body.get("challenge_id")
        challenge_token = body.get("challenge_token")
        mfa_code = str(body.get("mfa_code") or "").strip()
        sid = self._session_id()
        with SESSIONS_LOCK:
            pending = SESSIONS.get(sid) if sid else None

        if challenge_id and pending and pending.get("pending_api"):
            api: core.AdminApi = pending["pending_api"]
            try:
                data = api.post(
                    "/admin/auth/mfa/verify",
                    {
                        "challenge_id": challenge_id,
                        "challenge_token": challenge_token,
                        "code": mfa_code,
                    },
                )
            except core.ApiError as exc:
                self._send(
                    400,
                    {
                        "ok": False,
                        "error": exc.message,
                        "mfa_required": True,
                        "challenge_id": challenge_id,
                        "challenge_token": challenge_token,
                    },
                )
                return
            token = data.get("access_token")
            if not token:
                self._send(400, {"ok": False, "error": "MFA 验证响应缺少 access_token。"})
                return
            api.token = str(token)
            session = {
                "api": api,
                "password": pending["pending_password"],
                "mfa_required": True,
                "account": pending["pending_account"],
                "items": None,
            }
            with SESSIONS_LOCK:
                SESSIONS[sid] = session
            try:
                payload = state_payload(session)
            except core.ApiError as exc:
                self._handle_api_error(exc)
                return
            self._send(200, {"ok": True, **payload})
            return

        account = str(body.get("account") or "").strip()
        password = str(body.get("password") or "")
        if not account or not password:
            self._send(400, {"ok": False, "error": "请输入后台账号和密码。"})
            return
        api = core.AdminApi(BASE_URL)
        try:
            data = api.post("/admin/auth/login", {"account": account, "password": password})
        except core.ApiError as exc:
            self._send(400, {"ok": False, "error": exc.message})
            return

        new_sid = secrets.token_urlsafe(24)
        cookie_header = {"Set-Cookie": f"switch_sid={new_sid}; Path=/; HttpOnly; SameSite=Strict"}
        if data.get("mfa_required"):
            with SESSIONS_LOCK:
                SESSIONS[new_sid] = {
                    "pending_api": api,
                    "pending_password": password,
                    "pending_account": account,
                }
            self._send(
                200,
                {
                    "ok": True,
                    "mfa_required": True,
                    "challenge_id": data.get("challenge_id"),
                    "challenge_token": data.get("challenge_token"),
                },
                extra_headers=cookie_header,
            )
            return

        token = data.get("access_token")
        if not token:
            self._send(400, {"ok": False, "error": "登录响应缺少 access_token。"})
            return
        api.token = str(token)
        session = {"api": api, "password": password, "mfa_required": False, "account": account, "items": None}
        with SESSIONS_LOCK:
            SESSIONS[new_sid] = session
        try:
            payload = state_payload(session)
        except core.ApiError as exc:
            self._handle_api_error(exc)
            return
        self._send(200, {"ok": True, **payload}, extra_headers=cookie_header)

    def _handle_logout(self) -> None:
        sid = self._session_id()
        if sid:
            with SESSIONS_LOCK:
                SESSIONS.pop(sid, None)
        self._send(200, {"ok": True}, extra_headers={"Set-Cookie": "switch_sid=; Path=/; Max-Age=0; HttpOnly; SameSite=Strict"})

    def _handle_save_draft(self, session: dict, body: dict) -> None:
        raw_values = body.get("values")
        if not isinstance(raw_values, dict):
            self._send(400, {"ok": False, "error": "values 必须是对象。"})
            return
        items = session.get("items")
        if not items:
            try:
                local = core.read_local_state(ROOT)
                online = core.fetch_online_state(session["api"])
                items = core.build_items(local, online)
                session["items"] = items
            except core.ApiError as exc:
                self._handle_api_error(exc)
                return
        items_by_key = {item["key"]: item for item in items}
        errors: dict[str, str] = {}
        clean: dict[str, str] = {}
        for key, value in raw_values.items():
            text = str(value).strip()
            if text == "":
                continue
            item = items_by_key.get(str(key))
            if not item:
                errors[str(key)] = "未知参数，请刷新页面。"
                continue
            error = core.validate_value(item, text)
            if error:
                errors[str(key)] = error
                continue
            clean[str(key)] = text
        if errors:
            self._send(422, {"ok": False, "errors": errors})
            return
        draft_path = ROOT / core.DRAFT_RELATIVE
        draft = core.load_draft(draft_path)
        # 保留页面不展示、由脚本预置的模板正文同步项，避免网页保存草稿时被覆盖丢失。
        for key, value in draft.get("values", {}).items():
            if key.startswith(core.TEMPLATE_BODY_KEY_PREFIX) and key not in clean:
                clean[key] = value
        draft["values"] = clean
        core.save_draft(draft_path, draft, BASE_URL)
        self._send(200, {"ok": True, "count": len(clean), "updated_at": draft.get("updated_at")})

    def _handle_clear_draft(self, session: dict) -> None:
        draft_path = ROOT / core.DRAFT_RELATIVE
        draft_path.unlink(missing_ok=True)
        self._send(200, {"ok": True})

    def _handle_plan(self, session: dict) -> None:
        draft = core.load_draft(ROOT / core.DRAFT_RELATIVE)
        values = draft.get("values", {})
        if not values:
            self._send(400, {"ok": False, "error": "草稿为空，请先填写新参数并保存。"})
            return
        local = core.read_local_state(ROOT)
        try:
            online = core.fetch_online_state(session["api"])
        except core.ApiError as exc:
            self._handle_api_error(exc)
            return
        items = core.build_items(local, online)
        session["items"] = items
        errors, unknown_error = core.validate_draft_values(values, {item["key"]: item for item in items})
        if unknown_error:
            self._send(400, {"ok": False, "error": unknown_error})
            return
        if errors:
            message = "草稿校验失败：" + "；".join(f"{key}: {error}" for key, error in errors.items())
            self._send(422, {"ok": False, "error": message, "errors": errors})
            return
        plan = core.build_apply_plan(values, local, online)
        self._send(200, {"ok": True, "plan": plan, "count": len(plan)})

    def _handle_apply(self, session: dict, body: dict) -> None:
        reason = str(body.get("reason") or "").strip()
        if len(reason) < 4:
            self._send(400, {"ok": False, "error": "请填写至少 4 个字的操作原因。"})
            return
        mfa_code = str(body.get("mfa_code") or "").strip()
        if session.get("mfa_required") and not mfa_code:
            self._send(
                428,
                {"ok": False, "code": "MFA_REQUIRED", "error": "该账号启用了 MFA，请输入 MFA 验证码后重试。"},
            )
            return
        verify_body: dict[str, str] = {"password": session["password"]}
        if mfa_code:
            verify_body["mfa_code"] = mfa_code
        try:
            session["api"].post("/admin/auth/verify", verify_body)
        except core.ApiError as exc:
            if exc.code in (
                "ADMIN_MFA_CODE_INVALID",
                "ADMIN_AUTH_MFA_REQUIRED",
                "ADMIN_RECENT_VERIFICATION_REQUIRED",
            ):
                self._send(
                    428,
                    {"ok": False, "code": "MFA_REQUIRED", "error": exc.message or "请输入正确的 MFA 验证码。"},
                )
                return
            self._handle_api_error(exc)
            return

        draft = core.load_draft(ROOT / core.DRAFT_RELATIVE)
        values = draft.get("values", {})
        if not values:
            self._send(400, {"ok": False, "error": "草稿为空，请先填写新参数并保存。"})
            return
        try:
            result = core.execute_apply(ROOT, BASE_URL, session["api"], values, reason)
        except core.ApiError as exc:
            self._handle_api_error(exc)
            return
        except RuntimeError as exc:
            self._send(400, {"ok": False, "error": str(exc)})
            return
        except Exception as exc:  # noqa: BLE001
            self._send(500, {"ok": False, "error": f"替换异常：{exc}"})
            return
        session["items"] = None
        result["reminders"] = core.POST_APPLY_REMINDERS
        self._send(200 if result.get("ok") else 400, result)


def main() -> int:
    global ROOT, BASE_URL
    parser = argparse.ArgumentParser(description="微信小程序参数切换 - 本地网页版")
    parser.add_argument("--port", type=int, default=8765, help="监听端口（默认 8765，占用时自动顺延）")
    parser.add_argument("--root", default=None, help="项目根目录（默认脚本所在仓库根目录）")
    parser.add_argument(
        "--base-url",
        default=os.environ.get("TASK_MALL_BASE_URL", core.DEFAULT_BASE_URL),
        help=f"线上站点地址（默认 {core.DEFAULT_BASE_URL}）",
    )
    parser.add_argument("--no-browser", action="store_true", help="启动后不自动打开浏览器")
    args = parser.parse_args()

    ROOT = Path(args.root).resolve() if args.root else SCRIPT_DIR.parent
    BASE_URL = str(args.base_url).rstrip("/")
    if not (ROOT / core.MANIFEST_RELATIVE).exists():
        print(f"未找到 {ROOT / core.MANIFEST_RELATIVE}，请确认 --root 指向项目根目录。")
        return 1

    server = None
    port = args.port
    for candidate in range(args.port, args.port + 20):
        try:
            server = ThreadingHTTPServer(("127.0.0.1", candidate), Handler)
            port = candidate
            break
        except OSError:
            continue
    if server is None:
        print("端口均被占用，请使用 --port 指定其他端口。")
        return 1

    url = f"http://127.0.0.1:{port}/"
    print("微信小程序参数切换网页版已启动：")
    print(f"  {url}")
    print("仅监听本机 127.0.0.1；保持此窗口打开，按 Ctrl+C 停止服务。")
    if not args.no_browser:
        threading.Timer(0.6, lambda: webbrowser.open(url)).start()
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        print("\n已停止。")
    finally:
        server.server_close()
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except RuntimeError as exc:
        print(f"错误：{exc}")
        sys.exit(1)
