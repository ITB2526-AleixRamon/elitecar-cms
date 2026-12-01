#!/bin/bash
# =============================================================================
#  Construeix i publica la imatge d'Elite CAR a Docker Hub (Exercici 2 · Tasca 1).
#  Fa exactament els passos de docs/dockerhub.md; és opcional, però evita errors
#  de tecleig en els tags.
#
#  Ús (des de l'arrel del repositori, després de "docker login"):
#     scripts/dockerhub-publicar.sh <usuari_dockerhub> [versió]
#  Exemple:
#     scripts/dockerhub-publicar.sh elitecarg26 1.1.0
#  Sense versió, es fa servir la del plugin (capçalera "Version:").
# =============================================================================
set -euo pipefail
cd "$(dirname "$0")/.."

USUARI="${1:?Ús: $0 <usuari_dockerhub> [versió]}"
VERSIO="${2:-$(grep -m1 -oP 'Version:\s*\K[0-9.]+' plugin/elitecar-sentiment/elitecar-sentiment.php)}"
REPO="${USUARI}/elitecar-wordpress"

# Semver estricte: el tag de la imatge, la versió del plugin i el tag de git (vX.Y.Z) han de coincidir.
[[ "$VERSIO" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Versió no vàlida: $VERSIO (format X.Y.Z)"; exit 1; }

echo "== $(whoami)@$(hostname) · $(date '+%F %T') =="
echo "Imatge: ${REPO}:${VERSIO} i ${REPO}:latest"

# Sense sessió iniciada, el push fallaria al final (després de construir): millor avisar abans.
if ! grep -qs '"auths"\|"credsStore"' "${HOME}/.docker/config.json"; then
	echo "No hi ha cap sessió de Docker Hub. Executa primer:  docker login -u ${USUARI}"
	exit 1
fi

# 1) Construcció amb els dos tags alhora (mateixa imatge, mateix ID).
docker build -f docker/image/Dockerfile \
	--build-arg IMAGE_VERSION="${VERSIO}" \
	-t "${REPO}:${VERSIO}" \
	-t "${REPO}:latest" .

# 2) Publicació. El segon push és gairebé instantani: les capes ja hi són.
docker push "${REPO}:${VERSIO}"
docker push "${REPO}:latest"

# 3) Evidència: el digest identifica de manera única la imatge publicada.
echo
docker image inspect "${REPO}:${VERSIO}" --format 'Digest publicat: {{index .RepoDigests 0}}'
echo "Comprovació des d'una altra màquina (o després de docker image rm):"
echo "   docker pull ${REPO}:${VERSIO}"
echo "   docker run --rm --entrypoint wp ${REPO}:${VERSIO} plugin --version"
echo "Pàgina pública: https://hub.docker.com/r/${REPO}/tags"
