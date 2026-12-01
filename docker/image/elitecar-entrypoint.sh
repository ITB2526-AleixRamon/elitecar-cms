#!/bin/bash
# =============================================================================
#  Entrypoint d'Elite CAR. Embolcalla l'entrypoint oficial de WordPress i hi
#  afegeix el que l'oficial no fa:
#   1) copia el plugin de la imatge a /var/www/html, que és el directori que
#      comparteix amb Nginx (cms/wordpress): sempre hi ha la versió de la imatge;
#   2) espera la base de dades;
#   3) si cal, instal·la WordPress (WP_AUTO_INSTALL=1 i encara no instal·lat);
#   4) activa el plugin amb WP-CLI. L'activació és un estat de la BBDD, no d'un
#      fitxer: per això no es pot fer en construir la imatge.
#  Tot és idempotent: es pot reiniciar el contenidor tantes vegades com calgui.
# =============================================================================
set -Eeuo pipefail

log() { echo "[elitecar-entrypoint] $*" >&2; }

WEBROOT=/var/www/html
SRC=/usr/src/wordpress/wp-content

wait_for_db() {
	# Prova de connexió amb mysqli fent servir les mateixes variables que WordPress.
	local i
	for i in $(seq 1 60); do
		if php -r '
			$h = getenv("WORDPRESS_DB_HOST") ?: "db"; $p = 3306;
			if (strpos($h, ":") !== false) { [$h, $p] = explode(":", $h, 2); }
			mysqli_report(MYSQLI_REPORT_OFF);
			$c = @mysqli_connect($h, getenv("WORDPRESS_DB_USER"), getenv("WORDPRESS_DB_PASSWORD"), getenv("WORDPRESS_DB_NAME"), (int) $p);
			exit($c ? 0 : 1);'; then
			return 0
		fi
		sleep 3
	done
	return 1
}

setup() {
	# L'entrypoint oficial crea wp-config.php en arrencar; l'esperem.
	local i
	for i in $(seq 1 60); do
		[ -f "$WEBROOT/wp-config.php" ] && break
		sleep 1
	done

	# 1) Plugin i mu-plugins sempre a la versió de la imatge, encara que cms/wordpress
	#    tingui una versió anterior (per exemple, la v1.0.0 copiada a mà a la MV).
	#    En desenvolupament (docker-compose.dev.yml) el plugin és un bind mount del
	#    repositori i ECS_SYNC_PLUGIN=0 evita trepitjar-lo.
	mkdir -p "$WEBROOT/wp-content/plugins" "$WEBROOT/wp-content/mu-plugins"
	if [ "${ECS_SYNC_PLUGIN:-1}" = "1" ]; then
		rm -rf "$WEBROOT/wp-content/plugins/elitecar-sentiment"
		cp -a "$SRC/plugins/elitecar-sentiment" "$WEBROOT/wp-content/plugins/"
	fi
	cp -a "$SRC/mu-plugins/." "$WEBROOT/wp-content/mu-plugins/"

	if ! wait_for_db; then
		log "ERROR: la base de dades no respon. El plugin no s'ha pogut activar."
		return 0
	fi

	cd "$WEBROOT"

	# 2) Instal·lació inicial (només si WP_AUTO_INSTALL=1 i encara no està instal·lat).
	if ! wp core is-installed >/dev/null 2>&1; then
		if [ "${WP_AUTO_INSTALL:-0}" != "1" ]; then
			log "WordPress encara no està instal·lat i WP_AUTO_INSTALL!=1: s'espera que un altre node (o l'administrador) l'instal·li."
			for i in $(seq 1 100); do
				wp core is-installed >/dev/null 2>&1 && break
				sleep 6
			done
			wp core is-installed >/dev/null 2>&1 || return 0
		else
			: "${WP_URL:?Cal WP_URL}" "${WP_ADMIN_USER:?Cal WP_ADMIN_USER}" "${WP_ADMIN_PASSWORD:?Cal WP_ADMIN_PASSWORD}" "${WP_ADMIN_EMAIL:?Cal WP_ADMIN_EMAIL}"
			log "Instal·lant WordPress a ${WP_URL}"
			wp core install --url="$WP_URL" --title="${WP_TITLE:-Elite CAR}" \
				--admin_user="$WP_ADMIN_USER" --admin_password="$WP_ADMIN_PASSWORD" \
				--admin_email="$WP_ADMIN_EMAIL" --skip-email
			# Ajustos del lloc per a Elite CAR.
			wp option update blogdescription "Centro de alto rendimiento · entrenamiento en altitud" >/dev/null
			wp option update timezone_string "Europe/Madrid" >/dev/null
			wp rewrite structure '/%postname%/' >/dev/null
			# Comentaris: no cal un comentari aprovat previ per publicar (la moderació
			# continua activa per a enllaços i paraules bloquejades).
			wp option update comment_previously_approved 0 >/dev/null
			# Idioma del lloc (necessita sortida a Internet; si falla, es queda en anglès).
			if [ -n "${WP_LOCALE:-}" ]; then
				wp language core install "$WP_LOCALE" --activate >/dev/null 2>&1 \
					&& wp language plugin install --all "$WP_LOCALE" >/dev/null 2>&1 \
					|| log "No s'ha pogut descarregar l'idioma $WP_LOCALE"
			fi
			if [ "${WP_DEMO_CONTENT:-0}" = "1" ]; then
				wp post create --post_type=post --post_status=publish \
					--post_title="Programa de tecnificación en altitud 2027" \
					--post_content="<!-- wp:paragraph --><p>Concentraciones de 3 a 6 semanas a 2.100 m para federaciones y equipos profesionales: preparación física y psicológica y readaptación de lesiones. Déjanos tu comentario o tu duda.</p><!-- /wp:paragraph -->" >/dev/null
			fi
		fi
	fi

	# 3) Activació del plugin (si ja està actiu, WP-CLI només avisa).
	if wp plugin activate elitecar-sentiment >/dev/null 2>&1 || wp plugin is-active elitecar-sentiment; then
		log "Plugin elitecar-sentiment actiu ($(wp plugin get elitecar-sentiment --field=version 2>/dev/null || echo '?'))"
	else
		log "ERROR: no s'ha pogut activar el plugin"
	fi
}

# La preparació s'executa en segon pla perquè PHP-FPM arrenqui alhora
# (l'entrypoint oficial és qui copia WordPress, crea wp-config.php i arrenca php-fpm).
if [[ "${1:-}" == php-fpm* ]]; then
	setup &
fi

exec docker-entrypoint.sh "$@"
