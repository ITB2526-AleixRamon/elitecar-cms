# Elite CAR · CMS amb anàlisi de sentiment

Pràctica **AP04 – Evolutiu i desplegament del CMS (part 2)** · Mòdul 0376 · ASIXc2 · ITB · Grup 26
(Eduardo Perales, Steven Ramírez, Aleix Ramon).

WordPress 7.1.5 + MariaDB 11.4 + plugin propi `elitecar-sentiment`, que analitza el sentiment
dels comentaris amb un model de llenguatge **local** (Ollama) i hi publica una resposta automàtica.
Tot s'executa en servidors propis: cap text d'usuari surt de la infraestructura (requisit RGPD de la Part 1).

## Estructura

| Carpeta | Contingut | Exercici |
| --- | --- | --- |
| `plugin/elitecar-sentiment/` | Codi del plugin (captura, panell, client Ollama, publicació) | Ex. 1 |
| `docker/image/` | `Dockerfile`, entrypoint, PHP i mu-plugin de la imatge pròpia | Ex. 2 · T1 |
| `docker/test/` | `docker-compose.yml` de l'entorn de test (una MV a ISARD) + Nginx | Ex. 2 · T2 |
| `docker/ha/` | Configuració de producció multi-servidor: BBDD (+rèplica), CMS, Ollama, HAProxy, NFS | Ex. 3 |
| `docs/` | Documentació tècnica per a la memòria (en català) | Ex. 4 |
| `tests/` | Proves unitàries, joc de frases etiquetades, comparativa de models, simulador d'Ollama | Ex. 1-2 |
| `scripts/` | Certificats, claus de WordPress, prova de trànsit HA | Ex. 2-3 |

## Arrencada ràpida (entorn de test)

```bash
cd docker/test
cp .env.example .env && nano .env              # contrasenyes i IP de la MV
../../scripts/gen-wp-salts.sh                   # enganxar el resultat al .env
../../scripts/gen-selfsigned-cert.sh nginx/certs <IP_MV>
docker compose up -d --build
docker compose logs -f ollama-init              # descàrrega del model (primera vegada)
```

Després: `https://<IP_MV>/wp-admin` → menú **Sentiment IA**.

## Proves

```bash
php tests/run-unit-tests.php                                   # 25 casos límit de text
tests/compare-models.sh http://<ollama>:11434 qwen3:0.6b llama3.2:1b gemma2:2b
scripts/ha-traffic.sh https://<IP_balancejador> 20            # repartiment entre nodes
```

## Versions

Cada versió del repositori té una etiqueta git (`v1.0.0`) que coincideix amb l'etiqueta de la imatge
Docker (`elitecar/wordpress-sentiment:1.0.0`). Els secrets van sempre en fitxers `.env`, que no es versionen.

Documentació: [plugin](docs/plugin.md) · [annex de codi](docs/annex-codi.md) · [Dockerfile](docs/dockerfile.md) · [proves de test](docs/proves-test.md) · [alta disponibilitat](docs/ha-desplegament.md)
