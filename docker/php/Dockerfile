# PHP tools image: Composer, PHPCS, PHPStan and the WordPress test suite run here, so the host needs no PHP.
# The WP-CLI image already has PHP with mysqli, sodium and zip, the extensions the tests need. bin/composer picks
# the image for the PHP version asked for (8.3 by default, 8.1 for the oldest version the plugin supports).
ARG PHP_IMAGE=wordpress:cli-3.0.1-php8.3@sha256:ce858a4116effc45127173590cca21f7440fb9ec226e42f7e4056da25a64d4f2

FROM composer:2.11.3@sha256:7300b1d7254fa3d1db0d6b30f006f7898fc768f28db6720607cb66e59566032f AS composer

FROM ${PHP_IMAGE}

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_HOME=/tmp/composer \
	COMPOSER_NO_INTERACTION=1

WORKDIR /app
ENTRYPOINT []
CMD ["composer", "list"]
