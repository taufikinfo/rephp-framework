# RePHP Deployment Guide

This guide covers deploying RePHP applications to production environments, including server configuration, optimization, and monitoring.

## Table of Contents

1. [Production Requirements](#production-requirements)
2. [Server Configuration](#server-configuration)
3. [Application Optimization](#application-optimization)
4. [Deployment Strategies](#deployment-strategies)
5. [Monitoring and Logging](#monitoring-and-logging)
6. [Security Considerations](#security-considerations)
7. [Troubleshooting](#troubleshooting)

## Production Requirements

### System Requirements

- **PHP**: 8.1 or higher with required extensions
- **Web Server**: Apache 2.4+ or Nginx 1.18+
- **Database**: MySQL 8.0+ or PostgreSQL 13+
- **Memory**: Minimum 512MB RAM (2GB+ recommended)
- **Storage**: SSD recommended for better performance

### Required PHP Extensions

```bash
# Check required extensions
php -m | grep -E "(pdo|json|mbstring|openssl|curl|zip|xml|gd)"

# Install missing extensions (Ubuntu/Debian)
sudo apt-get install php8.1-pdo php8.1-mysql php8.1-mbstring php8.1-curl php8.1-zip php8.1-xml php8.1-gd

# Install missing extensions (CentOS/RHEL)
sudo yum install php81-php-pdo php81-php-mysqlnd php81-php-mbstring php81-php-curl php81-php-zip php81-php-xml php81-php-gd
```

### WebSocket Support

For real-time features, ensure your server supports WebSocket connections:

```bash
# Check if your server supports WebSockets
curl -i -N -H "Connection: Upgrade" -H "Upgrade: websocket" -H "Sec-WebSocket-Version: 13" -H "Sec-WebSocket-Key: test" http://your-domain.com:8080
```

## Server Configuration

### Apache Configuration

Create `.htaccess` in your document root:

```apache
# .htaccess
RewriteEngine On

# Handle WebSocket connections
RewriteCond %{HTTP:Upgrade} websocket [NC]
RewriteCond %{HTTP:Connection} upgrade [NC]
RewriteRule ^(.*)$ ws://localhost:8080/$1 [P,L]

# Handle regular HTTP requests
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^(.*)$ index.php [QSA,L]

# Security headers
Header always set X-Content-Type-Options nosniff
Header always set X-Frame-Options DENY
Header always set X-XSS-Protection "1; mode=block"
Header always set Strict-Transport-Security "max-age=63072000; includeSubDomains; preload"
Header always set Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'"

# Enable compression
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/plain
    AddOutputFilterByType DEFLATE text/html
    AddOutputFilterByType DEFLATE text/xml
    AddOutputFilterByType DEFLATE text/css
    AddOutputFilterByType DEFLATE application/xml
    AddOutputFilterByType DEFLATE application/xhtml+xml
    AddOutputFilterByType DEFLATE application/rss+xml
    AddOutputFilterByType DEFLATE application/javascript
    AddOutputFilterByType DEFLATE application/x-javascript
</IfModule>

# Cache static assets
<IfModule mod_expires.c>
    ExpiresActive on
    ExpiresByType text/css "access plus 1 year"
    ExpiresByType application/javascript "access plus 1 year"
    ExpiresByType image/png "access plus 1 year"
    ExpiresByType image/jpg "access plus 1 year"
    ExpiresByType image/jpeg "access plus 1 year"
    ExpiresByType image/gif "access plus 1 year"
    ExpiresByType image/svg+xml "access plus 1 year"
</IfModule>
```

### Nginx Configuration

Create `/etc/nginx/sites-available/rephp-app`:

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /var/www/rephp-app/public;
    index index.php;

    # Security headers
    add_header X-Content-Type-Options nosniff;
    add_header X-Frame-Options DENY;
    add_header X-XSS-Protection "1; mode=block";
    add_header Strict-Transport-Security "max-age=63072000; includeSubDomains; preload";

    # Gzip compression
    gzip on;
    gzip_vary on;
    gzip_min_length 1024;
    gzip_types text/plain text/css text/xml text/javascript application/javascript application/xml+rss application/json;

    # Handle WebSocket connections
    location /ws {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_read_timeout 86400;
    }

    # Handle PHP requests
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        
        # Security
        fastcgi_param PHP_VALUE "expose_php=0";
        fastcgi_hide_header X-Powered-By;
    }

    # Cache static assets
    location ~* \.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
    }

    # Deny access to sensitive files
    location ~ /\. {
        deny all;
        access_log off;
        log_not_found off;
    }

    location ~ /(composer\.(json|lock)|package\.(json|lock)|\.env) {
        deny all;
        access_log off;
        log_not_found off;
    }
}

# SSL configuration (recommended)
server {
    listen 443 ssl http2;
    server_name your-domain.com;
    
    ssl_certificate /path/to/your/certificate.crt;
    ssl_certificate_key /path/to/your/private.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-RSA-AES256-GCM-SHA512:DHE-RSA-AES256-GCM-SHA512:ECDHE-RSA-AES256-GCM-SHA384:DHE-RSA-AES256-GCM-SHA384;
    ssl_prefer_server_ciphers off;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 10m;

    # Include the same configuration as above
    # ... (rest of configuration)
}
```

### PHP-FPM Configuration

Optimize PHP-FPM for production in `/etc/php/8.1/fpm/pool.d/www.conf`:

```ini
[www]
user = www-data
group = www-data
listen = /var/run/php/php8.1-fpm.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

; Process management
pm = dynamic
pm.max_children = 50
pm.start_servers = 5
pm.min_spare_servers = 5
pm.max_spare_servers = 35
pm.max_requests = 1000

; Performance tuning
request_terminate_timeout = 60
rlimit_files = 65536
rlimit_core = 0

; Logging
php_admin_value[error_log] = /var/log/php8.1-fpm.log
php_admin_flag[log_errors] = on
```

## Application Optimization

### Environment Configuration

Create a production `.env` file:

```env
# Application
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com

# Database
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=your_database
DB_USERNAME=your_username
DB_PASSWORD=your_secure_password

# WebSocket
WS_HOST=0.0.0.0
WS_PORT=8080
WS_SSL=true

# Cache
CACHE_DRIVER=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=your_redis_password

# Session
SESSION_DRIVER=redis
SESSION_LIFETIME=120

# Security
APP_KEY=your-32-character-secret-key
CSRF_TOKEN_LIFETIME=3600

# Logging
LOG_LEVEL=error
LOG_CHANNEL=daily
```

### Composer Optimization

Optimize Composer for production:

```bash
# Install dependencies without dev packages
composer install --no-dev --optimize-autoloader --no-scripts

# Generate optimized autoloader
composer dump-autoload --optimize --no-dev

# Clear Composer cache
composer clear-cache
```

### PHP Configuration

Optimize `php.ini` for production:

```ini
; Basic settings
memory_limit = 256M
max_execution_time = 30
max_input_time = 60
post_max_size = 32M
upload_max_filesize = 32M

; OPcache (highly recommended)
opcache.enable=1
opcache.enable_cli=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0
opcache.revalidate_freq=0
opcache.save_comments=0
opcache.fast_shutdown=1

; Security
expose_php = Off
display_errors = Off
display_startup_errors = Off
log_errors = On
error_log = /var/log/php_errors.log

; Session security
session.cookie_httponly = 1
session.cookie_secure = 1
session.use_strict_mode = 1
session.cookie_samesite = "Strict"

; File uploads
file_uploads = On
upload_tmp_dir = /tmp
```

### Database Optimization

Optimize your database configuration:

```sql
-- MySQL optimization
SET GLOBAL innodb_buffer_pool_size = 1073741824; -- 1GB
SET GLOBAL innodb_log_file_size = 268435456; -- 256MB
SET GLOBAL innodb_flush_log_at_trx_commit = 2;
SET GLOBAL query_cache_size = 67108864; -- 64MB
SET GLOBAL query_cache_type = 1;

-- Add indexes for better performance
CREATE INDEX idx_posts_created_at ON posts(created_at);
CREATE INDEX idx_comments_post_id ON comments(post_id);
CREATE INDEX idx_sessions_last_activity ON sessions(last_activity);
```

## Deployment Strategies

### Manual Deployment

Basic deployment script (`deploy.sh`):

```bash
#!/bin/bash

# Configuration
APP_DIR="/var/www/rephp-app"
BACKUP_DIR="/var/backups/rephp-app"
GIT_REPO="https://github.com/your-username/rephp-app.git"
BRANCH="main"

# Create backup
echo "Creating backup..."
sudo mkdir -p $BACKUP_DIR
sudo cp -r $APP_DIR $BACKUP_DIR/backup-$(date +%Y%m%d-%H%M%S)

# Pull latest code
echo "Pulling latest code..."
cd $APP_DIR
sudo git fetch origin
sudo git reset --hard origin/$BRANCH

# Install dependencies
echo "Installing dependencies..."
sudo composer install --no-dev --optimize-autoloader

# Run migrations (if applicable)
echo "Running database migrations..."
sudo php artisan migrate --force

# Clear caches
echo "Clearing caches..."
sudo php artisan cache:clear
sudo php artisan config:clear
sudo php artisan route:clear

# Set permissions
echo "Setting permissions..."
sudo chown -R www-data:www-data $APP_DIR
sudo chmod -R 755 $APP_DIR
sudo chmod -R 775 $APP_DIR/storage
sudo chmod -R 775 $APP_DIR/bootstrap/cache

# Restart services
echo "Restarting services..."
sudo systemctl restart php8.1-fpm
sudo systemctl restart nginx

# Restart WebSocket server
echo "Restarting WebSocket server..."
sudo systemctl restart rephp-websocket

echo "Deployment completed successfully!"
```

### Automated Deployment with GitHub Actions

Create `.github/workflows/deploy.yml`:

```yaml
name: Deploy to Production

on:
  push:
    branches: [ main ]

jobs:
  deploy:
    runs-on: ubuntu-latest
    
    steps:
    - uses: actions/checkout@v3
    
    - name: Setup PHP
      uses: shivammathur/setup-php@v2
      with:
        php-version: '8.1'
        extensions: pdo, mysql, mbstring, curl, zip, xml, gd
        
    - name: Install dependencies
      run: composer install --no-dev --optimize-autoloader
      
    - name: Run tests
      run: ./vendor/bin/phpunit
      
    - name: Deploy to server
      uses: appleboy/ssh-action@v0.1.5
      with:
        host: ${{ secrets.HOST }}
        username: ${{ secrets.USERNAME }}
        key: ${{ secrets.SSH_KEY }}
        script: |
          cd /var/www/rephp-app
          git pull origin main
          composer install --no-dev --optimize-autoloader
          php artisan migrate --force
          php artisan cache:clear
          sudo systemctl restart php8.1-fpm
          sudo systemctl restart nginx
          sudo systemctl restart rephp-websocket
```

### Docker Deployment

Create `Dockerfile`:

```dockerfile
FROM php:8.1-fpm

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    nginx \
    supervisor

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www

# Copy application files
COPY . /var/www

# Install dependencies
RUN composer install --no-dev --optimize-autoloader

# Set permissions
RUN chown -R www-data:www-data /var/www \
    && chmod -R 755 /var/www \
    && chmod -R 775 /var/www/storage

# Copy configuration files
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# Expose ports
EXPOSE 80 8080

# Start supervisor
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
```

Create `docker-compose.yml`:

```yaml
version: '3.8'

services:
  app:
    build: .
    ports:
      - "80:80"
      - "8080:8080"
    volumes:
      - ./storage:/var/www/storage
    environment:
      - APP_ENV=production
      - DB_HOST=db
      - REDIS_HOST=redis
    depends_on:
      - db
      - redis
    networks:
      - rephp-network

  db:
    image: mysql:8.0
    environment:
      MYSQL_ROOT_PASSWORD: root_password
      MYSQL_DATABASE: rephp_app
      MYSQL_USER: rephp_user
      MYSQL_PASSWORD: rephp_password
    volumes:
      - mysql_data:/var/lib/mysql
    networks:
      - rephp-network

  redis:
    image: redis:7-alpine
    command: redis-server --requirepass redis_password
    volumes:
      - redis_data:/data
    networks:
      - rephp-network

volumes:
  mysql_data:
  redis_data:

networks:
  rephp-network:
    driver: bridge
```

## Monitoring and Logging

### Application Monitoring

Create a monitoring script (`monitor.php`):

```php
<?php

class ApplicationMonitor
{
    private array $metrics = [];
    
    public function checkHealth(): array
    {
        return [
            'database' => $this->checkDatabase(),
            'websocket' => $this->checkWebSocket(),
            'cache' => $this->checkCache(),
            'disk_space' => $this->checkDiskSpace(),
            'memory_usage' => $this->checkMemoryUsage(),
            'response_time' => $this->checkResponseTime()
        ];
    }
    
    private function checkDatabase(): bool
    {
        try {
            $pdo = new PDO($dsn, $username, $password);
            $pdo->query('SELECT 1');
            return true;
        } catch (Exception $e) {
            error_log("Database check failed: " . $e->getMessage());
            return false;
        }
    }
    
    private function checkWebSocket(): bool
    {
        $socket = @fsockopen('localhost', 8080, $errno, $errstr, 5);
        if ($socket) {
            fclose($socket);
            return true;
        }
        return false;
    }
    
    private function checkCache(): bool
    {
        try {
            $redis = new Redis();
            $redis->connect('127.0.0.1', 6379);
            $redis->ping();
            return true;
        } catch (Exception $e) {
            return false;
        }
    }
    
    private function checkDiskSpace(): array
    {
        $bytes = disk_free_space('/');
        $total = disk_total_space('/');
        $used_percent = (($total - $bytes) / $total) * 100;
        
        return [
            'free_bytes' => $bytes,
            'total_bytes' => $total,
            'used_percent' => round($used_percent, 2),
            'status' => $used_percent < 90 ? 'ok' : 'warning'
        ];
    }
    
    private function checkMemoryUsage(): array
    {
        $memory_usage = memory_get_usage(true);
        $memory_peak = memory_get_peak_usage(true);
        $memory_limit = ini_get('memory_limit');
        
        return [
            'current' => $memory_usage,
            'peak' => $memory_peak,
            'limit' => $memory_limit,
            'usage_percent' => round(($memory_usage / $this->parseMemoryLimit($memory_limit)) * 100, 2)
        ];
    }
    
    private function checkResponseTime(): float
    {
        $start = microtime(true);
        file_get_contents('http://localhost/health');
        return round((microtime(true) - $start) * 1000, 2); // milliseconds
    }
    
    private function parseMemoryLimit(string $limit): int
    {
        $unit = strtolower(substr($limit, -1));
        $value = (int) substr($limit, 0, -1);
        
        switch ($unit) {
            case 'g': return $value * 1024 * 1024 * 1024;
            case 'm': return $value * 1024 * 1024;
            case 'k': return $value * 1024;
            default: return $value;
        }
    }
}

// Usage
$monitor = new ApplicationMonitor();
$health = $monitor->checkHealth();

header('Content-Type: application/json');
echo json_encode($health, JSON_PRETTY_PRINT);
```

### Log Management

Configure log rotation in `/etc/logrotate.d/rephp-app`:

```
/var/log/rephp-app/*.log {
    daily
    missingok
    rotate 30
    compress
    delaycompress
    notifempty
    create 644 www-data www-data
    postrotate
        systemctl reload php8.1-fpm
    endscript
}
```

### Performance Monitoring

Create a performance monitoring script:

```php
<?php

class PerformanceMonitor
{
    private string $logFile;
    
    public function __construct(string $logFile = '/var/log/rephp-app/performance.log')
    {
        $this->logFile = $logFile;
    }
    
    public function logRequest(string $uri, float $responseTime, int $memoryUsage): void
    {
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'uri' => $uri,
            'response_time' => $responseTime,
            'memory_usage' => $memoryUsage,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'
        ];
        
        file_put_contents($this->logFile, json_encode($logEntry) . "\n", FILE_APPEND | LOCK_EX);
    }
    
    public function getSlowRequests(float $threshold = 1000): array
    {
        $slowRequests = [];
        $handle = fopen($this->logFile, 'r');
        
        if ($handle) {
            while (($line = fgets($handle)) !== false) {
                $entry = json_decode($line, true);
                if ($entry && $entry['response_time'] > $threshold) {
                    $slowRequests[] = $entry;
                }
            }
            fclose($handle);
        }
        
        return $slowRequests;
    }
}
```

## Security Considerations

### SSL/TLS Configuration

Ensure your SSL certificate is properly configured:

```bash
# Test SSL configuration
openssl s_client -connect your-domain.com:443 -servername your-domain.com

# Check certificate expiration
openssl x509 -in /path/to/certificate.crt -text -noout | grep "Not After"

# Set up automatic certificate renewal with Let's Encrypt
sudo certbot --nginx -d your-domain.com
sudo crontab -e
# Add: 0 12 * * * /usr/bin/certbot renew --quiet
```

### Firewall Configuration

Configure UFW (Ubuntu Firewall):

```bash
# Enable firewall
sudo ufw enable

# Allow SSH
sudo ufw allow ssh

# Allow HTTP and HTTPS
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp

# Allow WebSocket port (if needed)
sudo ufw allow 8080/tcp

# Deny all other incoming traffic
sudo ufw default deny incoming
sudo ufw default allow outgoing

# Check status
sudo ufw status verbose
```

### Security Headers

Implement additional security headers in your application:

```php
<?php

class SecurityHeaders
{
    public static function apply(): void
    {
        // Prevent XSS attacks
        header('X-XSS-Protection: 1; mode=block');
        
        // Prevent MIME type sniffing
        header('X-Content-Type-Options: nosniff');
        
        // Prevent clickjacking
        header('X-Frame-Options: DENY');
        
        // HSTS (HTTP Strict Transport Security)
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
        
        // Content Security Policy
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' https:; connect-src 'self' wss: https:;");
        
        // Referrer Policy
        header('Referrer-Policy: strict-origin-when-cross-origin');
        
        // Feature Policy
        header("Permissions-Policy: geolocation=(), microphone=(), camera=()");
    }
}

// Apply security headers
SecurityHeaders::apply();
```

## Troubleshooting

### Common Issues

#### WebSocket Connection Fails

```bash
# Check if WebSocket server is running
ps aux | grep websocket

# Check port availability
netstat -tlnp | grep :8080

# Check firewall rules
sudo ufw status

# Test WebSocket connection
wscat -c ws://localhost:8080
```

#### High Memory Usage

```bash
# Check PHP-FPM processes
ps aux | grep php-fpm

# Monitor memory usage
watch -n 1 'free -m'

# Check for memory leaks
valgrind --tool=memcheck --leak-check=full php your-script.php
```

#### Slow Database Queries

```sql
-- Enable slow query log
SET GLOBAL slow_query_log = 'ON';
SET GLOBAL long_query_time = 1;
SET GLOBAL slow_query_log_file = '/var/log/mysql/slow.log';

-- Analyze slow queries
mysqldumpslow /var/log/mysql/slow.log

-- Check for missing indexes
EXPLAIN SELECT * FROM your_table WHERE your_column = 'value';
```

#### Session Issues

```bash
# Check session storage
ls -la /var/lib/php/sessions/

# Check Redis connection (if using Redis sessions)
redis-cli ping

# Monitor session cleanup
tail -f /var/log/php8.1-fpm.log | grep session
```

### Performance Optimization

#### Enable OPcache

```bash
# Check if OPcache is enabled
php -m | grep -i opcache

# Monitor OPcache status
php -r "print_r(opcache_get_status());"

# Reset OPcache
php -r "opcache_reset();"
```

#### Database Query Optimization

```php
<?php

class QueryOptimizer
{
    private PDO $pdo;
    private array $queryLog = [];
    
    public function logQuery(string $query, float $executionTime): void
    {
        $this->queryLog[] = [
            'query' => $query,
            'time' => $executionTime,
            'timestamp' => microtime(true)
        ];
    }
    
    public function getSlowQueries(float $threshold = 0.1): array
    {
        return array_filter($this->queryLog, fn($log) => $log['time'] > $threshold);
    }
    
    public function optimizeQuery(string $query): string
    {
        // Add LIMIT clauses where missing
        if (stripos($query, 'SELECT') === 0 && stripos($query, 'LIMIT') === false) {
            $query .= ' LIMIT 1000';
        }
        
        // Add indexes suggestions
        if (preg_match('/WHERE\s+(\w+)\s*=/', $query, $matches)) {
            error_log("Consider adding index on column: " . $matches[1]);
        }
        
        return $query;
    }
}
```

### Backup and Recovery

#### Database Backup

```bash
#!/bin/bash

# Database backup script
DB_NAME="rephp_app"
DB_USER="backup_user"
DB_PASS="backup_password"
BACKUP_DIR="/var/backups/mysql"
DATE=$(date +%Y%m%d_%H%M%S)

# Create backup directory
mkdir -p $BACKUP_DIR

# Create database backup
mysqldump -u$DB_USER -p$DB_PASS $DB_NAME > $BACKUP_DIR/db_backup_$DATE.sql

# Compress backup
gzip $BACKUP_DIR/db_backup_$DATE.sql

# Remove backups older than 30 days
find $BACKUP_DIR -name "db_backup_*.sql.gz" -mtime +30 -delete

echo "Database backup completed: db_backup_$DATE.sql.gz"
```

#### Application Backup

```bash
#!/bin/bash

# Application backup script
APP_DIR="/var/www/rephp-app"
BACKUP_DIR="/var/backups/app"
DATE=$(date +%Y%m%d_%H%M%S)

# Create backup directory
mkdir -p $BACKUP_DIR

# Create application backup (excluding vendor and node_modules)
tar -czf $BACKUP_DIR/app_backup_$DATE.tar.gz \
    --exclude='vendor' \
    --exclude='node_modules' \
    --exclude='.git' \
    --exclude='storage/logs/*' \
    --exclude='storage/cache/*' \
    -C $(dirname $APP_DIR) $(basename $APP_DIR)

# Remove backups older than 7 days
find $BACKUP_DIR -name "app_backup_*.tar.gz" -mtime +7 -delete

echo "Application backup completed: app_backup_$DATE.tar.gz"
```

This comprehensive deployment guide covers all aspects of deploying RePHP applications to production environments. Follow these guidelines to ensure your application runs securely, efficiently, and reliably in production.