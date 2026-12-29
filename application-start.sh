#!/bin/bash
cd /var/www/html/tower
#sudo systemctl restart tower-queue@1 tower-queue@2
sudo -uapache php artisan up