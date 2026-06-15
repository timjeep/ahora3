#!/bin/bash
set -euo pipefail

sudo chown -R apache:apache /var/www/html/tower
sudo chmod -R g+w /var/www/html/tower
cd /var/www/html/tower/
if [ -s storage/logs/after-install.log ]; then
    sudo rm -f storage/logs/after-install.log
fi
if [ -s .env ]; then
    sudo rm -f .env
fi

# Get the SSM parameter name from environment variables or use default
SSM_PARAMETER_SECRETS=${SSM_PARAMETER_SECRETS:-"/tower/prod/env-secrets"}
AWS_REGION=${AWS_REGION:-"ca-central-1"}

# Create .env from .env.prod (in repo) + secrets from AWS SSM Parameter Store
echo "Building .env from .env.prod and AWS SSM secrets" | sudo tee -a storage/logs/after-install.log
echo "  - Base config: .env.prod" | sudo tee -a storage/logs/after-install.log
echo "  - Secrets: $SSM_PARAMETER_SECRETS" | sudo tee -a storage/logs/after-install.log

if [ ! -f .env.prod ]; then
    echo "ERROR: .env.prod not found in deployment" | sudo tee -a storage/logs/after-install.log
    exit 1
fi

sudo cp .env.prod /var/www/html/tower/.env

# Fetch secrets (sensitive credentials and API keys)
# Use /tmp for tmp files: ec2-user can write there; app dir is apache-owned after chown above
aws ssm get-parameter \
    --name "$SSM_PARAMETER_SECRETS" \
    --with-decryption \
    --region "$AWS_REGION" \
    --query Parameter.Value \
    --output text | tr -d $'\r' > /tmp/.env.secrets.tmp 2>&1

SECRETS_STATUS=$?

if [ $SECRETS_STATUS -eq 0 ]; then
    echo "" | sudo tee -a /var/www/html/tower/.env > /dev/null
    cat /tmp/.env.secrets.tmp | sudo tee -a /var/www/html/tower/.env > /dev/null
    rm -f /tmp/.env.secrets.tmp
    echo "Successfully merged .env.prod with secrets from AWS SSM Parameter Store" | sudo tee -a storage/logs/after-install.log
else
    rm -f /tmp/.env.secrets.tmp
    echo "Failed to retrieve secrets from AWS SSM Parameter Store" | sudo tee -a storage/logs/after-install.log
    exit 1
fi

# Verify the final file was created and has content
if [ -s /var/www/html/tower/.env ]; then
    echo "Final .env file created successfully ($(wc -l < /var/www/html/tower/.env) lines)" | sudo tee -a storage/logs/after-install.log
else
    echo "ERROR: Final .env file is empty or missing!" | sudo tee -a storage/logs/after-install.log
    exit 1
fi

# Apple Sign in with Apple: EC private key (.p8) from SSM (PEM text of the downloaded AuthKey)
SSM_PARAMETER_APPLE_AUTH_KEY=${SSM_PARAMETER_APPLE_AUTH_KEY:-"/tower/prod/AuthKey"}
APPLE_KEY_FILE="/var/www/html/tower/AuthKey.p8"

echo "Retrieving Apple AuthKey (.p8) from AWS SSM Parameter Store" | sudo tee -a storage/logs/after-install.log
echo "  - Parameter: $SSM_PARAMETER_APPLE_AUTH_KEY" | sudo tee -a storage/logs/after-install.log
echo "  - Install path: $APPLE_KEY_FILE (set APPLE_PRIVATE_KEY to this path in env-secrets)" | sudo tee -a storage/logs/after-install.log

aws ssm get-parameter \
    --name "$SSM_PARAMETER_APPLE_AUTH_KEY" \
    --with-decryption \
    --region "$AWS_REGION" \
    --query Parameter.Value \
    --output text | tr -d $'\r' > /tmp/apple_auth_key.p8.tmp

APPLE_KEY_STATUS=$?

if [ $APPLE_KEY_STATUS -eq 0 ] && [ -s /tmp/apple_auth_key.p8.tmp ]; then
    sudo mv /tmp/apple_auth_key.p8.tmp "$APPLE_KEY_FILE"
    sudo chmod 600 "$APPLE_KEY_FILE"
    sudo chown apache:apache "$APPLE_KEY_FILE"
    echo "Successfully installed Apple AuthKey to $APPLE_KEY_FILE" | sudo tee -a storage/logs/after-install.log
else
    rm -f /tmp/apple_auth_key.p8.tmp
    echo "ERROR: Failed to retrieve Apple AuthKey from SSM ($SSM_PARAMETER_APPLE_AUTH_KEY)" | sudo tee -a storage/logs/after-install.log
    exit 1
fi

# Retrieve GitHub OAuth token from SSM Parameter Store
GITHUB_TOKEN=$(aws ssm get-parameter \
    --name "github-oauth" \
    --with-decryption \
    --region "$AWS_REGION" \
    --query Parameter.Value \
    --output text 2>&1)
if [ $? -eq 0 ] && [ -n "$GITHUB_TOKEN" ]; then
    export COMPOSER_AUTH="{\"github-oauth\":{\"github.com\":\"$GITHUB_TOKEN\"}}"
    echo "Successfully retrieved GitHub OAuth token from SSM" | sudo tee -a storage/logs/after-install.log
else
    echo "ERROR: Failed to retrieve GitHub OAuth token from SSM" | sudo tee -a storage/logs/after-install.log
    exit 1
fi
sudo composer -n install 2>&1 | sudo tee -a storage/logs/after-install.log
sudo chown -R apache:apache /var/www/html/tower 2>&1 | sudo tee -a storage/logs/after-install.log
sudo chmod -R g+w /var/www/html/tower 2>&1 | sudo tee -a storage/logs/after-install.log
#sudo php artisan wayfinder:generate 2>&1 | sudo tee -a storage/logs/after-install.log
sudo chown -R apache:apache /var/www/html/tower 2>&1 | sudo tee -a storage/logs/after-install.log
sudo chmod -R g+w /var/www/html/tower 2>&1 | sudo tee -a storage/logs/after-install.log
sudo -u apache php artisan --force migrate 2>&1 | sudo tee -a storage/logs/after-install.log
sudo -u apache php artisan cache:clear 2>&1 | sudo tee -a storage/logs/after-install.log
sudo -u apache php artisan config:cache 2>&1 | sudo tee -a storage/logs/after-install.log
sudo -u apache php artisan view:cache 2>&1 | sudo tee -a storage/logs/after-install.log
sudo -u apache php artisan route:cache 2>&1 | sudo tee -a storage/logs/after-install.log
# npm run build needs to after the route:cache or we generate from the old routes
sudo npm install 2>&1 | sudo tee -a storage/logs/after-install.log
sudo npm run build 2>&1 | sudo tee -a storage/logs/after-install.log
sudo -u apache php artisan app:after-update 2>&1 | sudo tee -a storage/logs/after-install.log
NOW=$(date '+%Y-%m-%d %H:%M:%S %Z')
echo "Tower Update Completed ($NOW)" | sudo tee -a storage/logs/after-install.log
DEPLOY_SLACK_WEBHOOK_URL=$(grep -E '^AFTER_INSTALL_SLACK_WEBHOOK_URL=' /var/www/html/tower/.env | cut -d= -f2- | tr -d '"' | tr -d "'")
if [ -n "$DEPLOY_SLACK_WEBHOOK_URL" ]; then
    curl -sS -X POST -H 'Content-type: application/json' --data "{\"text\":\"Tower Updated! ($NOW)\"}" "$DEPLOY_SLACK_WEBHOOK_URL"
else
    echo "WARNING: AFTER_INSTALL_SLACK_WEBHOOK_URL not set, skipping Slack notification" | sudo tee -a storage/logs/after-install.log
fi
mail -s "Tower Update Log" -a storage/logs/after-install.log tmurphy@tech2tel.com < /dev/null
# Normalize runtime-write locations after any root-level install/build steps.
sudo chown -R apache:apache /var/www/html/tower/storage /var/www/html/tower/bootstrap/cache
sudo find /var/www/html/tower/storage /var/www/html/tower/bootstrap/cache -type d -exec chmod 775 {} \;
sudo find /var/www/html/tower/storage /var/www/html/tower/bootstrap/cache -type f -exec chmod 664 {} \;