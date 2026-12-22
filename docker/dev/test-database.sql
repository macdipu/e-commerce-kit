-- "php artisan test" uses its own database so your shop data is never wiped.
CREATE DATABASE IF NOT EXISTS hellosquare_test;
GRANT ALL PRIVILEGES ON hellosquare_test.* TO 'hellosquare'@'%';
