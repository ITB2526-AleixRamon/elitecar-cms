#!/bin/bash
# =============================================================================
#  Servidor NFS per als fitxers pujats (s'executa al HOST del servidor 1, com a root).
#  Ús:  sudo ./setup-nfs-server.sh <CMS1_IP> <CMS2_IP>
#
#  Clau dels permisos: dins del contenidor, WordPress escriu com a www-data
#  (UID/GID 33). Amb all_squash + anonuid/anongid=33, TOTA escriptura que arriba
#  per NFS es desa com a 33:33, sigui quin sigui l'usuari del client. Així els dos
#  nodes poden llegir i modificar els fitxers de l'altre sense errors de permisos.
# =============================================================================
set -euo pipefail
CMS1="${1:?IP del CMS 1}"; CMS2="${2:?IP del CMS 2}"
EXPORT=/srv/elitecar/uploads

apt-get update -qq && apt-get install -y -qq nfs-kernel-server
mkdir -p "$EXPORT"
chown 33:33 "$EXPORT"
chmod 2775 "$EXPORT"

# Només els dos CMS poden muntar l'export (no tota la xarxa).
OPTS="rw,sync,no_subtree_check,all_squash,anonuid=33,anongid=33"
grep -q "^$EXPORT " /etc/exports 2>/dev/null && sed -i "\#^$EXPORT #d" /etc/exports
echo "$EXPORT $CMS1($OPTS) $CMS2($OPTS)" >> /etc/exports

exportfs -ra
systemctl enable --now nfs-server
exportfs -v
