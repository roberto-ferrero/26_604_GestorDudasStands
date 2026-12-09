"""Cliente de la API de Several. Usa Python 3.10+ y la biblioteca estándar."""
import argparse
import getpass
import json
import mimetypes
import os
import secrets
import sys
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

ENDPOINT = "https://robertoferrero.es/visor/several/StandsDudas/api.php"


def multipart(path, note):
    boundary = "Stands" + secrets.token_hex(18)
    safe_name = path.name.replace('"', "_").replace("\r", "_").replace("\n", "_")
    mime = mimetypes.guess_type(path.name)[0] or "application/octet-stream"
    head = (
        f'--{boundary}\r\nContent-Disposition: form-data; name="note"\r\n\r\n'
        f'{note}\r\n--{boundary}\r\n'
        f'Content-Disposition: form-data; name="file"; filename="{safe_name}"\r\n'
        f'Content-Type: {mime}\r\n\r\n'
    )
    body = head.encode() + path.read_bytes() + f"\r\n--{boundary}--\r\n".encode()
    return body, f"multipart/form-data; boundary={boundary}"


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("method", choices=["GET", "POST", "PATCH"])
    parser.add_argument("route", help="Por ejemplo catalog o doubts/1/comments.")
    source = parser.add_mutually_exclusive_group()
    source.add_argument("--json", type=Path, help="Archivo JSON en UTF-8. Usa - para leer de stdin.")
    source.add_argument("--file", type=Path, help="Imagen o archivo GLB.")
    parser.add_argument("--note", default="", help="Comentario de versión GLB.")
    parser.add_argument("--output", type=Path, help="Destino de descarga del PDF, JSON o adjunto.")
    args = parser.parse_args()
    code = os.environ.get("STANDS_CODE") or getpass.getpass("Código del gestor: ")
    headers = {"X-Access-Code": code}
    body = None
    if args.json:
        raw = sys.stdin.buffer.read() if str(args.json) == "-" else args.json.read_bytes()
        body = json.dumps(json.loads(raw), ensure_ascii=False).encode()
        headers["Content-Type"] = "application/json"
    elif args.file:
        body, headers["Content-Type"] = multipart(args.file, args.note)
    url = ENDPOINT + "?" + urllib.parse.urlencode({"r": args.route})
    req = urllib.request.Request(url, method=args.method, headers=headers, data=body)
    try:
        with urllib.request.urlopen(req, timeout=180) as response:
            if args.output:
                with args.output.open("wb") as target:
                    import shutil
                    shutil.copyfileobj(response, target)
            elif response.headers.get_content_type() == "application/json":
                print(json.dumps(json.load(response), ensure_ascii=False, indent=2))
            else:
                parser.error("Indica --output para guardar el archivo binario.")
    except urllib.error.HTTPError as error:
        print(f"HTTP {error.code} · {error.read().decode(errors='replace')}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
