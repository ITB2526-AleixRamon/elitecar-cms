#!/bin/bash
# Genera les 8 claus/sals de WordPress en format .env (aleatòries, 64 caràcters).
# Ús: scripts/gen-wp-salts.sh >> docker/test/.env   (i esborrar les línies CANVIAR)
set -euo pipefail
for k in AUTH_KEY SECURE_AUTH_KEY LOGGED_IN_KEY NONCE_KEY AUTH_SALT SECURE_AUTH_SALT LOGGED_IN_SALT NONCE_SALT; do
  echo "WP_${k}=$(openssl rand -base64 48 | tr -d '\n=+/' | cut -c1-64)"
done
