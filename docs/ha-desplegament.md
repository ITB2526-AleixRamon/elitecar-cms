# Desplegament en alta disponibilitat (producció multi-servidor a ISARD)

Implementa el disseny de la Part 1 (3.1 Hardware) amb el producte final (CMS + plugin + Ollama). Hi afegeix el servidor d'IA que la Part 1 no preveia.

## 1. Arquitectura

```mermaid
flowchart TB
    U[Usuaris · xarxa interna ISARD] -->|HTTPS 443| LB
    subgraph LB_VM[MV LB · 1 vCPU · 2 GB]
      LB[HAProxy 3.0<br/>health checks actius<br/>stats :8404]
    end
    LB -->|HTTP 8080 · roundrobin| C1
    LB -->|HTTP 8080 · roundrobin| C2
    subgraph CMS1_VM[MV CMS 1 · 2 vCPU · 4 GB]
      C1[elitecar/wordpress-sentiment:1.0.0<br/>ECS_NODE_NAME=cms1]
    end
    subgraph CMS2_VM[MV CMS 2 · 2 vCPU · 4 GB]
      C2[elitecar/wordpress-sentiment:1.0.0<br/>ECS_NODE_NAME=cms2]
    end
    subgraph DB_VM[MV BBDD + NFS · 4 vCPU · 8 GB]
      DB[(MariaDB 11.4 primari)]
      NFS[[NFS /srv/elitecar/uploads<br/>all_squash → 33:33]]
    end
    subgraph OL_VM[MV IA · 4 vCPU · 8 GB]
      O[Ollama 0.40 · qwen3:0.6b]
    end
    REP[(MariaDB rèplica<br/>opcional)]
    C1 & C2 -->|3306| DB
    C1 & C2 -->|NFS v4.1| NFS
    C1 & C2 -->|11434 /api/generate| O
    DB -. binlog .-> REP
```

| Servidor | Rol | IP (exemple) | Ports oberts (només des de…) | Fitxers |
| --- | --- | --- | --- | --- |
| LB | HAProxy | 10.10.26.10 | 80, 443 (usuaris) · 8404 (administració) | `docker/ha/lb/` |
| CMS 1 | WordPress + plugin | 10.10.26.21 | 8080 (LB) | `docker/ha/cms/` |
| CMS 2 | WordPress + plugin | 10.10.26.22 | 8080 (LB) | `docker/ha/cms/` |
| BBDD | MariaDB + NFS | 10.10.26.30 | 3306, 2049 (CMS 1 i 2) | `docker/ha/db/`, `docker/ha/nfs/` |
| IA | Ollama | 10.10.26.40 | 11434 (CMS 1 i 2) | `docker/ha/ollama/` |
| Rèplica (opcional) | MariaDB read-only | 10.10.26.31 | 3306 (BBDD) | `docker/ha/db/replica/` |

> Si la quota d'ISARD no permet 5 MV, Ollama pot anar a la MV de BBDD (8 GB) amb un límit de memòria. És el "Servidor 4 (o compartit)" de l'enunciat. Cal dir-ho a la memòria com a compromís.

**Què es comparteix i què no.**

- **Base de dades**: contingut, comentaris, configuració del plugin i la seva taula. Els dos nodes veuen el mateix.
- **NFS**: només `wp-content/uploads` (fitxers pujats pels usuaris).
- **Codi del plugin**: no va a l'NFS. Va dins de la imatge Docker, i els dos nodes executen la mateixa versió (`1.0.0`). Posar codi en un NFS faria que un canvi manual afectés producció sense passar per una nova versió, i convertiria l'NFS en un punt de fallada també per al codi.
- **Sessions**: WordPress fa servir cookies signades amb les claus `AUTH_KEY`… Si són iguals als dos nodes (variables al `.env`), no cal "sticky sessions": qualsevol node valida la cookie.

## 2. Procediment pas a pas

Abans de començar, a **totes** les MV: Ubuntu 24.04, Docker Engine + Compose v2 (com a la Part 1), IP fixa a la interfície interna i el repositori clonat a `/opt/elitecar-cms`.

```bash
# A cada MV
sudo git clone <repo> /opt/elitecar-cms && cd /opt/elitecar-cms/docker/ha
sudo cp .env.example .env && sudo nano .env      # mateixos valors a TOTES les MV
```

**Pas 1 · Imatge als nodes CMS.** Construir-la a CMS 1 i passar-la a CMS 2 sense sortir de la xarxa interna:

```bash
# CMS 1
docker build -f /opt/elitecar-cms/docker/image/Dockerfile -t elitecar/wordpress-sentiment:1.0.0 /opt/elitecar-cms
docker save elitecar/wordpress-sentiment:1.0.0 | ssh admin@10.10.26.22 docker load
```

**Pas 2 · BBDD + NFS (servidor 1).**

```bash
cd /opt/elitecar-cms/docker/ha
sudo nfs/setup-nfs-server.sh 10.10.26.21 10.10.26.22
cd db && docker compose --env-file ../.env up -d && docker compose ps     # healthy
```

**Pas 3 · Ollama (servidor IA).**

```bash
cd /opt/elitecar-cms/docker/ha/ollama
docker compose --env-file ../.env up -d
docker compose --env-file ../.env exec ollama ollama pull qwen3:0.6b
sudo ufw allow from 10.10.26.21 to any port 11434 proto tcp
sudo ufw allow from 10.10.26.22 to any port 11434 proto tcp
```

> Ollama no té autenticació: l'únic control és la xarxa. El port es publica a la IP interna i el tallafocs només accepta els CMS. Atenció: Docker publica ports saltant-se les regles d'UFW de la cadena INPUT. Per això el port també es publica lligat a la IP interna i no a `0.0.0.0`.

**Pas 4 · Nodes CMS.**

```bash
sudo /opt/elitecar-cms/docker/ha/nfs/setup-nfs-client.sh 10.10.26.30     # prova el muntatge
cd /opt/elitecar-cms/docker/ha/cms
# CMS 1 (instal·la WordPress):
NODE_NAME=cms1 NODE_IP=10.10.26.21 WP_AUTO_INSTALL=1 docker compose --env-file ../.env up -d
# CMS 2 (espera la instal·lació i activa el plugin):
NODE_NAME=cms2 NODE_IP=10.10.26.22 WP_AUTO_INSTALL=0 docker compose --env-file ../.env up -d
docker compose logs wordpress | grep elitecar        # "Plugin elitecar-sentiment actiu"
```

**Pas 5 · Balancejador.**

```bash
cd /opt/elitecar-cms/docker/ha/lb
../../../scripts/gen-selfsigned-cert.sh certs 10.10.26.10
cat certs/elitecar.crt certs/elitecar.key > certs/elitecar.pem
docker compose --env-file ../.env up -d
```

Estadístiques: `http://10.10.26.10:8404`. `cms1` i `cms2` han d'aparèixer en verd (UP).

**Pas 6 (opcional) · Rèplica de la BBDD.** A la MV de rèplica: `cd db/replica && docker compose --env-file ../../.env up -d`. Comprovar-la amb `docker compose exec db-replica mariadb -uroot -p -e "SHOW REPLICA STATUS\G"` (`Slave_IO_Running: Yes`, `Slave_SQL_Running: Yes`).

## 3. Proves de tolerància a fallades

Totes les captures de terminal comencen amb `whoami; hostname; date`.

| Prova | Passos | Resultat esperat | Evidències |
| --- | --- | --- | --- |
| **H1 · Repartiment** | `scripts/ha-traffic.sh https://10.10.26.10 20` | ~10 respostes `200 cms1` i ~10 `200 cms2` | Terminal + stats HAProxy |
| **H2 · Caiguda d'un node** | A CMS 1: `docker compose stop wordpress`. Tornar a executar `ha-traffic.sh` | 20 × `200 cms2`, cap error. A stats, `cms1` en vermell (DOWN) en ~6 s (2 checks × 3 s) | Terminal CMS 1 + terminal client + stats |
| **H3 · Servei continu amb el plugin** | Amb CMS 1 aturat, publicar un comentari al web | Resposta automàtica publicada. A Registres, columna Node = `cms2` | Frontal + Registres |
| **H4 · Recuperació** | `docker compose start wordpress` a CMS 1 i repetir H1 | `cms1` torna a UP i rep trànsit | Stats + terminal |
| **H5 · Persistència de dades** | Pujar una imatge a Mèdia des d'un node; amb `ha-traffic` veure que l'altre node la serveix. Comprovar que el comentari de H3 existeix després de reiniciar els dos CMS | Fitxer present a `/srv/elitecar/uploads` (propietari 33:33) i visible des dels dos nodes; comentaris i registres intactes | `ls -ln` al servidor NFS + navegador |
| **H6 · Sessió entre nodes** | Iniciar sessió a l'admin i navegar diverses pàgines | No es demana tornar a iniciar sessió (claus compartides) | Navegador |
| **H7 · Ollama caigut** | Aturar Ollama i publicar un comentari | El web continua funcionant; el registre queda en `error` i després es pot reprocessar | Registres |

## 4. Punts únics de fallada (SPOF) i millores

L'arquitectura elimina el SPOF de la capa web, però no el de tota la plataforma. Cal dir-ho a la memòria:

| Component | SPOF? | Impacte si cau | Millora possible |
| --- | --- | --- | --- |
| Nodes CMS | No (2 nodes) | Cap: l'altre node absorbeix el trànsit | 3r node per poder fer manteniment sense perdre redundància |
| HAProxy | **Sí** | Web inaccessible | 2 HAProxy amb IP virtual compartida (keepalived/VRRP) |
| MariaDB | **Sí** (mitigat amb la rèplica) | Web caigut; la rèplica té les dades al dia | Promoció manual de la rèplica, o clúster Galera de 3 nodes |
| NFS | **Sí** | No es poden pujar ni servir fitxers nous; el text continua funcionant | GlusterFS replicat o NFS amb DRBD |
| Ollama | Parcial | Els comentaris es publiquen sense resposta automàtica (degradació controlada, estat `error` i reprocés) | Segon node Ollama darrere d'HAProxy |
