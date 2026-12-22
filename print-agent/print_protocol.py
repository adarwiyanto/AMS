"""Native handoff. Only a user-configured HTTPS AMS endpoint is trusted."""
import hashlib
import hmac
import re
from urllib.parse import parse_qs, urlencode, urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener

MAX_BYTES = 100 * 1024 * 1024
JOB_PATH = "/document_print_job.php"


def endpoint_for_base(base):
    base = base.strip().rstrip("/")
    u = urlsplit(base)
    # No credentials, query, fragment, escapes or traversal. Keep the endpoint
    # exact; do not ever dynamically trust a host from an incoming URI.
    if (u.scheme != "https" or not re.fullmatch(r"[A-Za-z0-9.-]+(?::[0-9]+)?", u.netloc)
            or not u.hostname or u.query or u.fragment or
            not re.fullmatch(r"(?:/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*", u.path)
            or (u.port is not None and not 1 <= u.port <= 65535)):
        raise ValueError("Masukkan alamat website AMS HTTPS yang benar (termasuk subfolder bila ada).")
    return base + JOB_PATH


def parse_job_uri(uri, trusted_endpoint):
    u = urlsplit(uri)
    if len(uri) > 2048 or u.scheme != "amsprint" or u.netloc != "job" or u.path not in ("", "/") or u.fragment:
        raise ValueError("Tautan cetak tidak valid.")
    params = parse_qs(u.query, strict_parsing=True, max_num_fields=2)
    if set(params) != {"endpoint", "ticket"} or any(len(v) != 1 for v in params.values()):
        raise ValueError("Tautan cetak tidak valid.")
    endpoint, ticket = params["endpoint"][0], params["ticket"][0]
    if not trusted_endpoint or endpoint != trusted_endpoint:
        raise ValueError("Alamat AMS belum didaftarkan atau tidak sesuai. Buka Print Agent dan daftarkan alamat yang benar.")
    if (not endpoint.endswith(JOB_PATH) or endpoint_for_base(endpoint[:-len(JOB_PATH)]) != endpoint
            or not re.fullmatch(r"[a-f0-9]{64}", ticket)):
        raise ValueError("Tiket cetak tidak valid.")
    return endpoint, ticket


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def fetch_job(uri, trusted_endpoint, opener=None):
    endpoint, ticket = parse_job_uri(uri, trusted_endpoint)
    request = Request(endpoint, data=urlencode({"ticket": ticket}).encode("ascii"),
                      headers={"Accept": "application/pdf", "Cache-Control": "no-store",
                               "Content-Type": "application/x-www-form-urlencoded"},
                      method="POST")
    try:
        # No automatic redirects: a one-time bearer ticket must not be
        # forwarded to any endpoint other than the registered server.
        with (opener or build_opener(NoRedirect())).open(request, timeout=30) as response:
            if response.status != 200 or response.headers.get_content_type() != "application/pdf":
                raise ValueError("Server tidak mengirimkan PDF cetak.")
            digest = response.headers.get("X-AMS-PDF-SHA256", "")
            if not re.fullmatch(r"[a-f0-9]{64}", digest):
                raise ValueError("Server tidak mengirimkan hash integritas PDF.")
            data = response.read(MAX_BYTES + 1)
            if len(data) > MAX_BYTES or not data.startswith(b"%PDF-"):
                raise ValueError("PDF cetak tidak valid atau terlalu besar.")
            if not hmac.compare_digest(hashlib.sha256(data).hexdigest(), digest):
                raise ValueError("Integritas PDF cetak gagal.")
            return data
    except ValueError:
        raise
    except Exception:
        # Never include a bearer ticket, patient info or an arbitrary remote
        # error message in a local dialog/log.
        raise RuntimeError("Pengambilan dokumen gagal. Periksa internet atau buat tiket Cetak baru dari AMS.") from None
