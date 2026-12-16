from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json

from app.solver import solve

MAX_BODY = 4 * 1024 * 1024


class Handler(BaseHTTPRequestHandler):
    def do_GET(self):
        if self.path != "/health":
            self.send_error(404)
            return
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.end_headers()
        self.wfile.write(b'{"status":"ok"}')

    def do_POST(self):
        if self.path != "/v1/solve":
            self.send_error(404)
            return
        try:
            length = int(self.headers.get("Content-Length", "0"))
            if length <= 0 or length > MAX_BODY:
                raise ValueError("invalid request size")
            result = solve(json.loads(self.rfile.read(length)))
            body = json.dumps(result, ensure_ascii=False, separators=(",", ":")).encode()
            self.send_response(200)
        except (ValueError, KeyError, TypeError, RuntimeError) as error:
            body = json.dumps({"error": str(error)[:200]}, ensure_ascii=False).encode()
            self.send_response(422 if isinstance(error, (ValueError, KeyError, TypeError)) else 503)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, format, *args):
        # Request bodies and staff identifiers must not enter service logs.
        return


if __name__ == "__main__":
    ThreadingHTTPServer(("0.0.0.0", 8000), Handler).serve_forever()
