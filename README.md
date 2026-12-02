# COACHTECH 勤怠管理アプリ

従業員の出退勤や休憩を記録し、勤怠を管理するWebアプリケーションです。

## 環境構築

Dockerを起動し、このリポジトリをクローンして、プロジェクトのルートディレクトリに移動してください。WindowsではWSLのターミナルで実行してください。

### 1. 環境変数の設定

```bash
cp .env.example .env
```

`.env` のDB・メール設定を以下に合わせてください。

```dotenv
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password

MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
```

### 2. PHPの依存関係をインストール

```bash
docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$(pwd):/var/www/html" -w /var/www/html \
  -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
  laravelsail/php82-composer:latest \
  composer install
```

### 3. Sailの起動とDBの初期化

```bash
./vendor/bin/sail up -d --build
./vendor/bin/sail ps
```

MySQLが `healthy` になったら、以下を実行してください。

```bash
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
```

### 4. Viteの起動

```bash
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

Viteが起動したら、ターミナルを開いたままブラウザでアプリにアクセスしてください。

## 使用技術（実行環境）

- PHP 8.2.36
- Laravel 10.50.5
- MySQL 8.4
- Laravel Sail / Docker
- Vite 5.4.21

## ER図

DB設計とマイグレーションの確定後に掲載します。

## URL

- アプリケーション：[http://localhost](http://localhost)
- phpMyAdmin：[http://localhost:8080](http://localhost:8080)
- Mailpit：[http://localhost:8025](http://localhost:8025)

## ログイン情報

一般ユーザー・管理者のテストアカウントは、シーダー実装と動作確認後に記載します。