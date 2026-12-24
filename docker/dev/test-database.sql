-- "php artisan test" uses its own database so your shop data is never wiped.
CREATE DATABASE IF NOT EXISTS ecom_test;
GRANT ALL PRIVILEGES ON ecom_test.* TO 'ecom'@'%';
