#!/bin/bash
# =============================================================================
#  Prepara cms/ abans del primer "docker compose up". Es pot tornar a executar:
#  no trepitja res que ja existeixi.
#    1) .env a partir de .env.example (i avisa si queden valors CANVIAR);
#    2) certificat autosignat per a Nginx (mateixa ordre openssl que a la MV);
#    3) directori wordpress/ amb propietari www-data (UID 33): la imatge no
#       s'executa com a root i ha de poder escriure-hi.
#  Ús:  cd cms && ./preparar.sh
# =============================================================================
set -euo pipefail
cd "$(dirname "$0")"

if [ ! -f .env ]; then
	cp .env.example .env
	echo "[1/3] Creat .env a partir de .env.example: edita'l (nano .env) i torna a executar."
	exit 1
fi
if grep -v '^#' .env | grep -q 'CANVIAR'; then
	echo "[1/3] Encara hi ha valors CANVIAR al .env:"; grep -n '^[^#].*CANVIAR' .env; exit 1
fi
echo "[1/3] .env correcte"

if [ -f nginx/ssl/selfsigned.crt ] && [ -f nginx/ssl/selfsigned.key ]; then
	echo "[2/3] Certificat ja existent: $(openssl x509 -in nginx/ssl/selfsigned.crt -noout -subject -enddate | tr '\n' ' ')"
else
	mkdir -p nginx/ssl
	openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
		-keyout nginx/ssl/selfsigned.key \
		-out nginx/ssl/selfsigned.crt \
		-subj "/C=ES/ST=Local/L=Local/O=elitecar/CN=localhost"
	chmod 600 nginx/ssl/selfsigned.key   # la clau privada només la llegeix el propietari (el màster de Nginx és root)
	echo "[2/3] Certificat autosignat creat a nginx/ssl/ (365 dies)"
fi

mkdir -p wordpress
if [ "$(stat -c '%u' wordpress)" != "33" ]; then
	echo "[3/3] Canviant el propietari de wordpress/ a 33:33 (www-data del contenidor). Cal sudo:"
	sudo chown -R 33:33 wordpress
else
	echo "[3/3] wordpress/ ja és de www-data (33)"
fi
echo "Fet. Ara:  docker compose up -d --build   i   docker compose logs -f ollama-init"
