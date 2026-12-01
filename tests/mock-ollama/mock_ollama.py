#!/usr/bin/env python3
"""
SIMULADOR d'Ollama NOMÉS per a proves automàtiques del plugin, sense model real.
NO serveix com a evidència de funcionament ni per al vídeo: la demo s'ha de fer
amb Ollama i un model real.

Imita /api/generate i /api/tags i permet forçar casos límit amb MOCK_MODE:
  ok       -> classificació per paraules clau + resposta curta
  think    -> afegeix un bloc <think>...</think> abans de la resposta
  long     -> resposta de ~400 caràcters (comprova el retall a 200)
  garbage  -> etiqueta inventada (comprova l'etiqueta de reserva)
  http500  -> error HTTP 500
  slow     -> triga MOCK_DELAY segons (comprova el timeout)
"""
import json, os, re, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

MODE = os.environ.get("MOCK_MODE", "ok")
DELAY = float(os.environ.get("MOCK_DELAY", "90"))
KEYWORDS = [
    ("enuig", r"vergony|indignat|fatal|inacceptable|enfadat|ràbia|indignad|inaceptable|enfadad"),
    ("malestar", r"decebut|trist|cansat|malament|dolor|preocupat|decepcionad|cansad|preocupad"),
    ("alegria", r"genial|increïble|gràcies|content|fantàstic|encantat|perfecte|espectacular|mejorado|gracias|encantad"),
    ("sorpresa", r"no m'esperava|sorpr|de veritat\?|wow|inesperat|no me esperaba|inesperad"),
]

def classify(text):
    low = text.lower()
    for label, pattern in KEYWORDS:
        if re.search(pattern, low):
            return label
    return "neutralitat"

class Handler(BaseHTTPRequestHandler):
    def _send(self, code, payload):
        body = json.dumps(payload, ensure_ascii=False).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):
        if self.path == "/api/tags":
            return self._send(200, {"models": [{"name": "mock:latest"}, {"name": "qwen3:0.6b"}]})
        self._send(404, {"error": "not found"})

    def do_POST(self):
        if self.path != "/api/generate":
            return self._send(404, {"error": "not found"})
        req = json.loads(self.rfile.read(int(self.headers.get("Content-Length", 0))) or b"{}")
        prompt = req.get("prompt", "")
        m = re.search(r'Comentari: "(.*?)"', prompt, re.S)
        user_text = m.group(1) if m else prompt
        if MODE == "http500":
            return self._send(500, {"error": "simulated failure"})
        if MODE == "slow":
            time.sleep(DELAY)
        if "format" in req:  # crida d'anàlisi amb sortida estructurada
            label = "felicitat" if MODE == "garbage" else classify(user_text)
            out = json.dumps({"sentiment": label})
        elif re.search(r"Sentiment detectat: |El comentario expresa ", prompt):  # crida de resposta
            # Accepta el prompt antic (català) i l'actual (castellà) del plugin.
            label = re.search(r"(?:Sentiment detectat:|El comentario expresa) ([^\s.]+)", prompt).group(1)
            replies = {
                "alegria": "Ens fa molt feliç que l'experiència a Elite CAR hagi estat a l'altura. Us esperem a la propera concentració.",
                "malestar": "Sentim que no hagi anat com esperaves. Escriu-nos per missatge privat i el teu entrenador de referència et contactarà avui mateix.",
                "enuig": "Lamentem molt la situació. Ho estem revisant amb l'equip i et contactarem en privat en menys de 24 hores per solucionar-ho.",
                "sorpresa": "Sí, el programa inclou proves de rendiment en altitud des del primer dia. Si vols, t'enviem el calendari detallat.",
            }
            out = replies.get(label, "El programa de tecnificació obre inscripcions al gener. Trobaràs dates i requisits a la secció de programes.")
            if MODE == "long":
                out = (out + " ") * 4 + "😀"
        else:
            out = classify(user_text) if MODE != "garbage" else "felicitat"
        if MODE == "think":
            out = "<think>Analitzo el to del missatge...</think>\n" + out
        self._send(200, {"model": req.get("model"), "response": out, "done": True})

    def log_message(self, fmt, *args):
        print("[mock-ollama] " + fmt % args, flush=True)

if __name__ == "__main__":
    print(f"[mock-ollama] mode={MODE} escoltant a :11434", flush=True)
    ThreadingHTTPServer(("0.0.0.0", 11434), Handler).serve_forever()
