#!/bin/sh
set -e

echo "=== HotelManagementSystem Docker Entrypoint ==="

# Wait for database to be ready
echo "Waiting for database..."
until php -r "new PDO('mysql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT'), getenv('DB_USER'), getenv('DB_PASSWORD'));" 2>/dev/null; do
    echo "Database is unavailable - sleeping"
    sleep 2
done
echo "Database is up!"

# Symfony Runtime requires a readable .env file; create one from the
# Docker template if missing. Real env vars from docker-compose win over it.
if [ ! -f .env ]; then
    echo "Creating .env from .env.docker template..."
    cp .env.docker .env
fi

# Install composer dependencies if vendor doesn't exist
if [ ! -d "vendor" ] || [ ! -f "vendor/autoload.php" ]; then
    echo "Installing composer dependencies..."
    composer install --no-interaction --prefer-dist --optimize-autoloader
    chown -R www-data:www-data vendor
fi

# Create var directories and set permissions (www-data runs the FPM workers)
mkdir -p var/cache var/log public/uploads config/jwt
chown -R www-data:www-data var public/uploads config/jwt
chmod -R 777 var public/uploads

# Generate JWT keys if they don't exist
if [ ! -f "config/jwt/private.pem" ]; then
    echo "Generating JWT keypair..."
    php bin/console lexik:jwt:generate-keypair --overwrite --no-interaction
    chown -R www-data:www-data config/jwt
fi

# Run database migrations
echo "Running database migrations..."
php bin/console doctrine:database:create --if-not-exists --no-interaction 2>/dev/null || true
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration 2>/dev/null || true

# Clear cache
echo "Clearing cache..."
php bin/console cache:clear --no-interaction 2>/dev/null || true

# Install assets
echo "Installing assets..."
php bin/console assets:install --no-interaction 2>/dev/null || true

# Ensure FPM workers (www-data) can write to runtime dirs after root-run setup
chown -R www-data:www-data var public/uploads config/jwt 2>/dev/null || true

echo "=== Setup complete! ==="

exec "$@"
