# Elite CAR · CMS amb anàlisi de sentiment

Pràctica **AP04 – Evolutiu i desplegament del CMS (part 2)** · Mòdul 0376 · ASIXc2 · ITB · Grup 26
(Eduardo Perales, Steven Ramírez, Aleix Ramon).

WordPress 7.1.5 (PHP-FPM) darrere de Nginx amb HTTPS, MariaDB i el plugin propi
**Elite CAR - Analizador de Sentimientos IA** (`elitecar-sentiment`). Quan algú comenta al portal,
el plugin desa el text, n'obté el to amb un model de llenguatge **local** (Ollama) i hi publica
una resposta. Cap text surt dels servidors d'Elite CAR (requisit RGPD de la Part 1).

## Estructura

| Carpeta | Contingut | Exercici |
| --- | --- | --- |
| `plugin/elitecar-sentiment/` | Plugin. Un fitxer per tasca: `includes/tasca1-captura.php` … `tasca4-resposta.php` | Ex. 1 |
| `docker/image/` | `Dockerfile` de la imatge pròpia (WordPress FPM + plugin), entrypoint i PHP | Ex. 2 · T1 |
| `cms/` | Entorn de test de la MV **CMS-Docker**: `docker-compose.yml`, `nginx/`, `wordpress/` | Ex. 2 · T2 |
| `scripts/dockerhub-publicar.sh` | Construeix i puja la imatge a Docker Hub | Ex. 2 · T1 |
| `tests/` | Proves unitàries, comparativa de models i simulador d'Ollama (només per a proves automàtiques) | Ex. 1-2 |
| `docs/` | Documentació tècnica per a la memòria (en català) | Ex. 4 |

## Requisits

Docker Engine amb Compose v2, 4 vCPU i 8 GB de RAM (la MV de test en té 7,8 útils) (Ollama i el model fan servir fins a 3 GB). Sense GPU.

## Arrencada ràpida (MV de test)

```bash
cd cms
./preparar.sh                       # crea .env (edita'l i torna-ho a executar), certificat TLS i permisos
docker compose up -d --build        # o, amb la imatge de Docker Hub: docker compose pull && docker compose up -d --no-build
docker compose logs -f ollama-init  # primera vegada: descàrrega del model
```

- Web: `https://localhost` (certificat autosignat) · Administració: **Sentiment IA**
- phpMyAdmin: `http://127.0.0.1:8080` (o el port de `PMA_PORT` al `.env`; a la MV CMS-Docker, 8090), només des de la mateixa MV
- Imatge publicada: `https://hub.docker.com/r/<usuari>/elitecar-wordpress` (etiquetes `1.1.0` i `latest`)

Comprovació ràpida del plugin, sense Docker: `php tests/run-unit-tests.php` (32 proves).

## Documentació

- [Plugin](docs/plugin.md): funcionament, taula, decisions i **personalització**
- [Annex de codi comentat](docs/annex-codi.md): lectura de paràmetres, captura i crida a la IA
- [Imatge Docker](docs/dockerfile.md) i [publicació a Docker Hub](docs/dockerhub.md)
- [Pla de proves](docs/proves-test.md): proves a la MV, captures i resultats amb el model real

Documents de treball del grup per tancar l'entrega (en castellà; es poden treure del repositori un cop lliurat):
[checklist d'entrega](docs/checklist-lliurament.md) · [informe final](docs/informe-final.md).

## Estat

Versió `1.1.0` provada a la MV de test amb `llama3.2:1b`: 32/32 proves unitàries i flux complet
(captura, anàlisi i resposta publicada) amb el model real. Dades i limitacions a
[`docs/proves-test.md`](docs/proves-test.md), bloc D.

## Versions

La versió del plugin, l'etiqueta de la imatge i el tag de git coincideixen: plugin `1.1.0`
→ imatge `<usuari>/elitecar-wordpress:1.1.0` (i `latest`) → tag `v1.1.0`.
La `1.0.0` era la Tasca 1 sola, la que ja funcionava a la MV. Els secrets van sempre al `.env`, que no es versiona.
