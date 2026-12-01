# Publicació de la imatge a Docker Hub (Exercici 2 · Tasca 1)

Objectiu: que la imatge `elitecar-wordpress` estigui a Docker Hub i que qualsevol màquina amb
Docker la pugui descarregar i executar sense construir-la.

Substituïu `<usuari>` pel vostre usuari de Docker Hub (el mateix que poseu a `DOCKERHUB_USER` del `cms/.env`).

## 0. Abans de començar

- Compte a <https://hub.docker.com> (gratuït). Recomanat: **Account settings → Personal access tokens → Generate** amb permís *Read & Write* i fer-lo servir com a contrasenya. És revocable i no exposa la contrasenya del compte.
- Repositori **públic** `elitecar-wordpress` (es crea sol en el primer `push`; també es pot crear abans des de la web amb una descripció).
- La imatge **no conté cap secret**: contrasenyes i claus van al `.env`, que el `.dockerignore` exclou. És el que fa defensable publicar-la en un registre extern encara que les dades del client siguin on-premise.

## 1. Iniciar sessió

```bash
whoami; hostname; date
docker login -u <usuari>          # enganxeu el token quan demani "Password"
```

## 2. Construir amb els dos tags

```bash
cd ~/elitecar-cms                  # arrel del repositori
docker build -f docker/image/Dockerfile \
  -t <usuari>/elitecar-wordpress:1.1.0 \
  -t <usuari>/elitecar-wordpress:latest .
docker image ls <usuari>/elitecar-wordpress   # els dos tags tenen el mateix IMAGE ID
```

- `1.1.0`: versió fixa. Mai es reutilitza per a un altre contingut.
- `latest`: «l'última publicada». Còmode, però per desplegar es fa servir sempre la fixa.

## 3. Pujar-la

```bash
docker push <usuari>/elitecar-wordpress:1.1.0
docker push <usuari>/elitecar-wordpress:latest    # gairebé instantani: les capes ja hi són
docker image inspect <usuari>/elitecar-wordpress:1.1.0 --format '{{index .RepoDigests 0}}'
```

Alternativa en una sola ordre (fa els passos 2 i 3 i mostra el digest): `scripts/dockerhub-publicar.sh <usuari> 1.1.0`.

## 4. Verificar-la des d'una altra màquina

A una altra MV, o a la mateixa després d'esborrar la imatge local (`docker image rm <usuari>/elitecar-wordpress:1.1.0 <usuari>/elitecar-wordpress:latest`):

```bash
whoami; hostname; date
docker pull <usuari>/elitecar-wordpress:1.1.0          # el digest ha de coincidir amb el del pas 3
docker run --rm --entrypoint wp <usuari>/elitecar-wordpress:1.1.0 --info | head -5
docker run --rm --entrypoint ls <usuari>/elitecar-wordpress:1.1.0 /usr/src/wordpress/wp-content/plugins
```

I l'entorn complet amb la imatge descarregada, sense construir res:

```bash
cd ~/elitecar-cms/cms && ./preparar.sh
docker compose pull wordpress && docker compose up -d --no-build
```

## Evidències (captures)

| Cas | Què s'ha de veure |
| --- | --- |
| D01 | `docker login` amb *Login Succeeded* |
| D02 | `docker image ls` amb els tags `1.1.0` i `latest` (mateix IMAGE ID) |
| D03 | `docker push` dels dos tags i el digest |
| D04 | Pàgina `https://hub.docker.com/r/<usuari>/elitecar-wordpress/tags` amb els dos tags |
| D05 | `docker pull` a una altra màquina (hostname diferent) i `ls` del plugin dins la imatge |

## Nova versió

Canvi al plugin → pujar la versió a la capçalera i a `ELITECAR_VERSION` (p. ex. `1.1.1`) → construir
i publicar `:1.1.1` i `:latest` → `IMAGE_TAG=1.1.1` al `.env` → tag git `v1.1.1`.
