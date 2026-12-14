FROM php:8.2-apache

# Installer l'extension pdo_pgsql pour PostgreSQL / Supabase
RUN apt-get update && apt-get install -y libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

# Activer mod_rewrite d'Apache et créer l'alias /dcsi pour la compatibilité des chemins
RUN a2enmod rewrite \
    && echo "Alias /dcsi /var/www/html" >> /etc/apache2/sites-available/000-default.conf

# Copier les fichiers de l'application
COPY . /var/www/html/

EXPOSE 80
CMD ["apache2-foreground"]
