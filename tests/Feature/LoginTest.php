<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshVerifiedTestingDatabase;
    }

    public function refreshDatabase(): void
    {
        if (DB::connection()->getDatabaseName() !== 'testing') {
            throw new RuntimeException('テスト用DB testing を指定してください。');
        }

        $this->refreshVerifiedTestingDatabase();
    }

    /**
     * @dataProvider invalidLoginInputs
     */
    public function test_login_displays_the_required_error_message(
        string $path,
        bool $isAdmin,
        array $overrides,
        string $field,
        string $message,
    ): void {
        $password = 'test-password';
        $user = User::factory()->create([
            'email' => 'login-test@example.com',
            'password' => Hash::make($password),
            'admin_status' => $isAdmin,
        ]);

        $input = array_replace([
            'email' => $user->email,
            'password' => $password,
        ], $overrides);

        $this->from($path)
            ->post($path, $input)
            ->assertRedirect($path)
            ->assertSessionHasErrors([$field => $message]);

        $this->assertGuest();
    }

    public static function invalidLoginInputs(): array
    {
        return [
            '一般：メールアドレス未入力' => [
                '/login', false, ['email' => ''],
                'email', 'メールアドレスを入力してください',
            ],
            '一般：パスワード未入力' => [
                '/login', false, ['password' => ''],
                'password', 'パスワードを入力してください',
            ],
            '一般：登録内容と不一致' => [
                '/login', false, ['email' => 'unknown@example.com'],
                'email', 'ログイン情報が登録されていません',
            ],
            '管理者：メールアドレス未入力' => [
                '/admin/login', true, ['email' => ''],
                'email', 'メールアドレスを入力してください',
            ],
            '管理者：パスワード未入力' => [
                '/admin/login', true, ['password' => ''],
                'password', 'パスワードを入力してください',
            ],
            '管理者：登録内容と不一致' => [
                '/admin/login', true, ['email' => 'unknown@example.com'],
                'email', 'ログイン情報が登録されていません',
            ],
        ];
    }
}
