#!/bin/sh
set -e

# Production refuses to start with a placeholder of .env.prod.dist ("replace-me-..."): a forgotten secret would
# otherwise run silently. The PostgreSQL password is checked through the two addresses that repeat it.
if [ "${APP_ENV:-}" = 'prod' ]; then
	for variable in APP_SECRET DATABASE_URL LOCK_DSN; do
		eval "value=\${$variable:-}"
		case "$value" in
		*replace-me*)
			echo "Refusing to start: $variable still holds the placeholder of .env.prod.dist (replace-me-...). Replace every placeholder in .env.prod (see docs/deploiement.md)." >&2
			exit 1
			;;
		esac
	done
fi

# RUN_MIGRATIONS=0: do not migrate (the worker waits for the database but leaves the migrations to the php service).
# SKIP_BOOTSTRAP=1: another container (the php service) owns composer install and migrations on the
# shared bind mount; this one (e.g. the Messenger worker) starts only once it is healthy.
if [ "${SKIP_BOOTSTRAP:-0}" != '1' ] && { [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ]; }; then
	if [ -z "$(ls -A 'vendor/' 2>/dev/null)" ]; then
		composer install --prefer-dist --no-progress --no-interaction
	fi

	# Display information about the current project
	# Or about an error in project initialization
	php bin/console -V

	if grep -q ^DATABASE_URL= .env; then
		echo 'Waiting for database to be ready...'
		ATTEMPTS_LEFT_TO_REACH_DATABASE=60
		until [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ] || DATABASE_ERROR=$(php bin/console dbal:run-sql -q "SELECT 1" 2>&1); do
			if [ $? -eq 255 ]; then
				# If the Doctrine command exits with 255, an unrecoverable error occurred
				ATTEMPTS_LEFT_TO_REACH_DATABASE=0
				break
			fi
			sleep 1
			ATTEMPTS_LEFT_TO_REACH_DATABASE=$((ATTEMPTS_LEFT_TO_REACH_DATABASE - 1))
			echo "Still waiting for database to be ready... Or maybe the database is not reachable. $ATTEMPTS_LEFT_TO_REACH_DATABASE attempts left."
		done

		if [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ]; then
			echo 'The database is not up or not reachable:'
			echo "$DATABASE_ERROR"
			exit 1
		else
			echo 'The database is now ready and reachable'
		fi

		if [ "${RUN_MIGRATIONS:-1}" = '1' ] && find ./migrations -iname '*.php' -print -quit | grep --quiet .; then
			php bin/console doctrine:migrations:migrate --no-interaction --all-or-nothing
		fi
	fi

	echo 'PHP app ready!'
fi

exec docker-php-entrypoint "$@"
