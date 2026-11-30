#!/bin/bash
# Als servidors CMS (com a root): només cal el client NFS. El muntatge el fa Docker
# (volum "uploads" del compose), així que no cal tocar /etc/fstab.
# Prova manual opcional:  sudo ./setup-nfs-client.sh <DB_IP>
set -euo pipefail
apt-get update -qq && apt-get install -y -qq nfs-common
if [ -n "${1:-}" ]; then
  showmount -e "$1"
  mkdir -p /mnt/nfs-test && mount -t nfs4 "$1:/srv/elitecar/uploads" /mnt/nfs-test
  touch /mnt/nfs-test/.prova-$(hostname) && ls -ln /mnt/nfs-test && umount /mnt/nfs-test
fi
