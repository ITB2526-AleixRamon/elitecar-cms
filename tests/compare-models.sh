#!/bin/bash
# =============================================================================
#  Comparativa de models per a l'anàlisi de sentiment (recerca per a la Tasca 2).
#  Envia cada frase de tests/sentiment-dataset.csv a Ollama amb el MATEIX prompt
#  i format que fa servir el plugin, i mesura l'encert i el temps de resposta.
#
#  Ús (a la MV de test, amb els models ja descarregats):
#    tests/compare-models.sh http://localhost:11434 qwen3:0.6b llama3.2:1b gemma2:2b
#  Si Ollama no publica el port, executar-ho des d'un contenidor de la xarxa:
#    docker compose exec wordpress bash -c '...'  (o publicar 11434 temporalment)
#  Requereix: curl, jq, python3.
# =============================================================================
set -euo pipefail
OLLAMA="${1:?Cal la URL base del servidor Ollama}"; shift
DATA="$(dirname "$0")/sentiment-dataset.csv"
LABELS='["alegria","malestar","neutralitat","enuig","sorpresa"]'
OUT="model-comparison-$(date +%Y%m%d-%H%M).csv"
echo "model,esperat,obtingut,encert,ms,text" > "$OUT"
echo "== $(whoami)@$(hostname) · $(date '+%F %T') =="

for MODEL in "$@"; do
  ok=0; total=0; sum=0
  # Primera crida per carregar el model a memòria (no compta al temps).
  curl -s "$OLLAMA/api/generate" -d "{\"model\":\"$MODEL\",\"prompt\":\"hola\",\"stream\":false,\"think\":false}" >/dev/null || true
  while IFS=, read -r expected text; do
    [ "$expected" = "esperat" ] && continue
    text=$(printf '%s' "$text" | sed 's/^"//; s/"$//')
    prompt="Ets l'analista de comunicació d'Elite CAR, un centre d'alt rendiment esportiu. Classifica el sentiment del comentari d'un usuari en UNA sola etiqueta d'aquesta llista: alegria, malestar, neutralitat, enuig, sorpresa.

Comentari: \"$text\"

Normes:
- Respon només amb l'etiqueta, en minúscules i tal com apareix a la llista.
- No afegeixis explicacions, signes de puntuació ni cap altre text.
- Si el sentiment no és clar o el text és purament informatiu, respon \"neutralitat\".

Etiqueta:"
    body=$(jq -n --arg m "$MODEL" --arg p "$prompt" --argjson l "$LABELS" \
      '{model:$m,prompt:$p,stream:false,think:false,options:{temperature:0.2,num_predict:40},format:{type:"object",properties:{sentiment:{type:"string",enum:$l}},required:["sentiment"]}}')
    start=$(date +%s%3N)
    resp=$(curl -s "$OLLAMA/api/generate" -d "$body" | jq -r '.response // empty' | jq -r '.sentiment // empty' 2>/dev/null || true)
    ms=$(( $(date +%s%3N) - start ))
    hit=0; [ "$resp" = "$expected" ] && hit=1 && ok=$((ok+1))
    total=$((total+1)); sum=$((sum+ms))
    printf '%s,%s,%s,%d,%d,"%s"\n' "$MODEL" "$expected" "${resp:-ERROR}" "$hit" "$ms" "$text" >> "$OUT"
  done < "$DATA"
  printf '%-15s encert %2d/%d (%3d%%)  temps mitjà %5d ms\n' "$MODEL" "$ok" "$total" $((ok*100/total)) $((sum/total))
done
echo "Detall: $OUT"
