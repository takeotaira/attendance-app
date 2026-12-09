<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class RegistrationTest extends TestCase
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
     * @dataProvider invalidRegistrationInputs
     */
    public function test_registration_displays_the_required_error_message(
        array $overrides,
        string $field,
        string $message,
    ): void {
        $this->from('/register')
            ->post('/register', array_replace($this->validInput(), $overrides))
            ->assertRedirect('/register')
            ->assertSessionHasErrors([$field => $message]);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public static function invalidRegistrationInputs(): array
    {
        return [
            '名前が未入力' => [
                ['name' => ''],
                'name',
                'お名前を入力してください',
            ],
            'メールアドレスが未入力' => [
                ['email' => ''],
                'email',
                'メールアドレスを入力してください',
            ],
            'パスワードが8文字未満' => [
                ['password' => '1234567', 'password_confirmation' => '1234567'],
                'password',
                'パスワードは8文字以上で入力してください',
            ],
            '確認用パスワードが不一致' => [
                ['password_confirmation' => 'different-password'],
                'password_confirmation',
                'パスワードと一致しません',
            ],
            'パスワードが未入力' => [
                ['password' => ''],
                'password',
                'パスワードを入力してください',
            ],
        ];
    }

    public function test_valid_registration_saves_the_user(): void
    {
        $input = $this->validInput();

        $this->post('/register', $input)
            ->assertSessionHasNoErrors()
            ->assertRedirect('/attendance');

        $this->assertDatabaseHas('users', [
            'name' => $input['name'],
            'email' => $input['email'],
        ]);

        $user = User::query()->where('email', $input['email'])->firstOrFail();

        $this->assertTrue(Hash::check($input['password'], $user->password));
        $this->assertAuthenticatedAs($user);
    }

    private function validInput(): array
    {
        return [
            'name' => '登録テストユーザー',
            'email' => 'registration@example.com',
            'password' => 'test-password',
            'password_confirmation' => 'test-password',
        ];
    }
}
