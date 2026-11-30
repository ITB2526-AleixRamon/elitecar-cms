#!/bin/bash
# Envia N peticions al balancejador i compta quin node respon cada vegada
# (capçalera X-Served-By). Serveix per a les proves 2 i 3 d'alta disponibilitat.
# Ús: scripts/ha-traffic.sh https://<LB_IP> [N]
set -uo pipefail
URL="${1:?URL del balancejador}"; N="${2:-20}"
echo "== $(whoami)@$(hostname) · $(date '+%F %T') · $N peticions a $URL =="
for i in $(seq 1 "$N"); do
  out=$(curl -sk -o /dev/null -D - -w 'HTTP=%{http_code}' "$URL/wp-login.php" 2>/dev/null)
  node=$(printf '%s' "$out" | grep -i '^x-served-by:' | awk '{print $2}' | tr -d '\r')
  code=$(printf '%s' "$out" | grep -o 'HTTP=[0-9]*' | cut -d= -f2)
  printf '%s %s\n' "${code:-000}" "${node:-cap}"
  sleep 0.5
done | sort | uniq -c
