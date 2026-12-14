#!/bin/sh
# Builds the local site from nothing, or brings it up to date: WordPress, the theme and plugin, the pages, the
# settings and the sample leads. Every step checks what is there first, so it is safe to run again.
# Run by the wpcli service: `docker compose run --rm wpcli`.
set -eu

: "${WP_URL:?WP_URL is required}"
: "${WP_ADMIN_PASSWORD:?WP_ADMIN_PASSWORD is required}"

for part in "themes/alder-finch/theme.json" "plugins/af-estimates/af-estimates.php"; do
	if [ ! -f "wp-content/$part" ]; then
		echo "Missing wp-content/$part: the theme and the plugin must be in this checkout before seeding." >&2
		exit 1
	fi
done

if ! wp core is-installed 2>/dev/null; then
	wp core install \
		--url="$WP_URL" \
		--title="Alder & Finch Renovation" \
		--admin_user=sam \
		--admin_password="$WP_ADMIN_PASSWORD" \
		--admin_email=sam@alderfinch.example \
		--skip-email
fi

wp option update blogdescription "Kitchen and bathroom remodels in Tacoma, WA"
wp option update timezone_string America/Los_Angeles
wp rewrite structure '/%postname%/'

for unused in akismet hello; do
	if wp plugin is-installed "$unused"; then
		wp plugin delete "$unused"
	fi
done

wp theme activate alder-finch
wp plugin activate af-estimates

# Required rather than run with eval-file, so the file can declare strict types like the rest of the PHP.
wp eval 'require "/seed/seed.php";'
wp rewrite flush

echo "Done: $WP_URL (sign in at $WP_URL/wp-admin/ as sam)."
