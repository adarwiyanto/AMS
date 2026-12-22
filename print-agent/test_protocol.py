import hashlib
import unittest
from email.message import Message
from urllib.parse import urlencode

from print_protocol import endpoint_for_base, parse_job_uri, fetch_job

BASE = "https://practice.example/AMS"
ENDPOINT = BASE + "/document_print_job.php"
TICKET = "ab" * 32
URI = "amsprint://job?" + urlencode({"endpoint": ENDPOINT, "ticket": TICKET})


class FakeResponse:
    status = 200

    def __init__(self, data, digest=None):
        self.data = data
        self.headers = Message()
        self.headers["Content-Type"] = "application/pdf"
        self.headers["X-AMS-PDF-SHA256"] = digest or hashlib.sha256(data).hexdigest()

    def read(self, limit):
        return self.data[:limit]

    def __enter__(self):
        return self

    def __exit__(self, *args):
        pass


class FakeOpener:
    def __init__(self, response):
        self.response = response
        self.request = None

    def open(self, request, timeout):
        self.request = request
        return self.response


class TestProtocol(unittest.TestCase):
    def test_base_and_handoff(self):
        self.assertEqual(endpoint_for_base(BASE + "/"), ENDPOINT)
        self.assertEqual(parse_job_uri(URI, ENDPOINT), (ENDPOINT, TICKET))

    def test_untrusted_uri(self):
        for uri in [URI + "&ticket=" + TICKET, URI.replace("practice.example", "malicious.example"),
                    URI.replace(TICKET, "123"), URI.replace("amsprint:", "https:"),
                    URI + "#fragment"]:
            with self.assertRaises(ValueError):
                parse_job_uri(uri, ENDPOINT)
        for base in ["http://practice.example", "https://user@practice.example",
                     BASE + "?foo=x", BASE + "/../secret", BASE + "/%2e%2e"]:
            with self.assertRaises(ValueError):
                endpoint_for_base(base)

    def test_fetch_in_memory_with_post_and_digest(self):
        data = b"%PDF-1.4\nfixture"
        opener = FakeOpener(FakeResponse(data))
        self.assertEqual(fetch_job(URI, ENDPOINT, opener), data)
        self.assertEqual(opener.request.get_method(), "POST")
        self.assertEqual(opener.request.full_url, ENDPOINT)
        self.assertEqual(opener.request.data, ("ticket=" + TICKET).encode())
        with self.assertRaises(ValueError):
            fetch_job(URI, ENDPOINT, FakeOpener(FakeResponse(data, "0" * 64)))
