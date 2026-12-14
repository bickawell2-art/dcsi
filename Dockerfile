FROM php:8.2-apache

# Installer l'extension pdo_pgsql pour PostgreSQL / Supabase
RUN apt-get update && apt-get install -y libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

# Activer mod_rewrite d'Apache
RUN a2enmod rewrite

# Copier les fichiers de l'application
COPY . /var/www/html/

EXPOSE 80
CMD ["apache2-foreground"]
