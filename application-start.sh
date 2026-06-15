#!/bin/bash
cd /var/www/html/tower
#sudo systemctl restart drone-queue@1 drone-queue@2
sudo -uapache php artisan up