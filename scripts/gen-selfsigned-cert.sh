#!/bin/bash
# Genera un certificat autosignat per al proxy (entorn de test / aula).
# Ús: scripts/gen-selfsigned-cert.sh <carpeta_destí> <IP_o_nom>
set -euo pipefail
DIR="${1:?carpeta destí}"; CN="${2:-localhost}"
mkdir -p "$DIR"
SAN="DNS:localhost"
if [[ "$CN" =~ ^[0-9.]+$ ]]; then SAN="$SAN,IP:$CN"; else SAN="$SAN,DNS:$CN"; fi
openssl req -x509 -nodes -newkey rsa:2048 -days 365 \
  -subj "/C=ES/O=Elite CAR/CN=$CN" -addext "subjectAltName=$SAN" \
  -keyout "$DIR/elitecar.key" -out "$DIR/elitecar.crt"
chmod 600 "$DIR/elitecar.key"
echo "Certificat creat a $DIR (CN=$CN)"
