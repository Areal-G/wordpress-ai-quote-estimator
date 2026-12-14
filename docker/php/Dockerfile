# PHP tools image: Composer, PHPCS, PHPStan and the WordPress test suite run here, so the host needs no PHP.
# The WP-CLI image already has PHP 8.3 with mysqli, sodium and zip, the extensions the tests need.
FROM wordpress:cli-php8.3

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_HOME=/tmp/composer \
	COMPOSER_NO_INTERACTION=1

WORKDIR /app
ENTRYPOINT []
CMD ["composer", "list"]
