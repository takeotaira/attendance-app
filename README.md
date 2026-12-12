# COACHTECH 勤怠管理アプリ

## 環境構築

1. Dockerを起動し、このリポジトリをクローンして、プロジェクトのルートディレクトリへ移動します。WindowsではWSLのターミナルで実行します。

2. 初回セットアップ用の環境ファイルを作成します。

   ```bash
   cp .env.example .env
   ```

   `.env` の設定を以下に合わせます。

   ```dotenv
   APP_URL=http://localhost

   DB_CONNECTION=mysql
   DB_HOST=mysql
   DB_PORT=3306
   DB_DATABASE=laravel
   DB_USERNAME=sail
   DB_PASSWORD=password

   MAIL_MAILER=smtp
   MAIL_HOST=mailpit
   MAIL_PORT=1025
   MAIL_USERNAME=null
   MAIL_PASSWORD=null
   MAIL_ENCRYPTION=null
   ```

3. PHPの依存関係をインストールし、Sailを起動します。

   ```bash
   docker run --rm \
     -u "$(id -u):$(id -g)" \
     -v "$(pwd):/var/www/html" \
     -w /var/www/html \
     -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
     laravelsail/php82-composer:latest \
     composer install

   ./vendor/bin/sail up -d --build
   ./vendor/bin/sail ps
   ```

4. MySQLが `healthy` になったら、アプリケーションキーを生成し、マイグレーションとシーディングを実行します。

   ```bash
   ./vendor/bin/sail artisan key:generate
   ./vendor/bin/sail artisan migrate --seed
   ```

5. CSSとJavaScriptをビルドします。

   ```bash
   ./vendor/bin/sail npm install &&
   ./vendor/bin/sail npm run build &&
   test -s public/build/manifest.json &&
   rm -f public/hot
   ```

## 使用技術（実行環境）

- PHP 8.2.36
- Laravel 10.50.5
- MySQL 8.4
- Laravel Sail / Docker
- Laravel Fortify / Laravel Sanctum
- Blade / Vite 5.4.21
- Mailpit / PHPUnit

## ER図

![勤怠管理アプリのER図](er-diagram.png)

## URL

- 開発環境：[http://localhost/](http://localhost/)
- 一般ユーザーログイン：[http://localhost/login](http://localhost/login)
- 管理者ログイン：[http://localhost/admin/login](http://localhost/admin/login)
- phpMyAdmin：[http://localhost:8080/](http://localhost:8080/)
- Mailpit：[http://localhost:8025/](http://localhost:8025/)

### 確認用ログイン情報

| 権限 | メールアドレス | パスワード |
|---|---|---|
| 一般ユーザー | `user1@example.com` | `password` |
| 一般ユーザー | `user2@example.com` | `password` |
| 管理者 | `user3@example.com` | `password` |

確認用アカウントはシーディングで作成され、メール認証済みです。