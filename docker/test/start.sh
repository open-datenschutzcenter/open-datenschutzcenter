#!/bin/sh
set -e
php bin/console cache:clear
php bin/console doctrine:migrations:migrate --no-interaction
php docker/test/seed.php
echo ""
echo "Bereit: ${TEST_URL} (Benutzer: chef@test.local, Passwort: test)"
exec php -d variables_order=EGPCS -S 0.0.0.0:8001 -t public docker/test/router.php
