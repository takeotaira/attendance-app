<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>メール認証</title>
</head>
<body>
    <main>
        <h1>メールアドレスの認証</h1>
        <p>登録したメールアドレスに届いたメールを開き、認証リンクをクリックしてください。</p>

        @if (session('status') === 'verification-link-sent')
            <p role="status">認証メールを再送しました。</p>
        @endif

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit">認証メールを再送する</button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">ログアウト</button>
        </form>
    </main>
</body>
</html>
