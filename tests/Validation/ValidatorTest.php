<?php
namespace Tests\Validation;

use Core\Attributes\Email;
use Core\Attributes\In;
use Core\Attributes\IsArray;
use Core\Attributes\Length;
use Core\Attributes\Regex;
use Core\Attributes\Required;
use Core\Exceptions\ValidationException;
use Core\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testAcceptsValidInput(): void
    {
        $errors = (new Validator())->validate([
            'name' => 'Ana Souza',
            'username' => 'ana_souza',
            'email' => 'ana@example.com',
            'password' => 'secret123',
            'role' => 'admin',
        ], RegisterFixture::class);

        $this->assertSame([], $errors);
    }

    public function testReportsEveryRequiredField(): void
    {
        $errors = (new Validator())->validate([], RegisterFixture::class);

        $this->assertSame(
            ['name', 'username', 'email', 'password', 'role'],
            array_keys($errors)
        );
        $this->assertSame(['The name field is required.'], $errors['name']);
    }

    public function testReportsInvalidEmail(): void
    {
        $errors = (new Validator())->validate(['email' => 'not-an-email'], RegisterFixture::class);

        $this->assertSame(['The email field must be a valid email address.'], $errors['email']);
    }

    public function testReportsPasswordBelowMinimumLength(): void
    {
        $errors = (new Validator())->validate(['password' => 'short'], RegisterFixture::class);

        $this->assertSame(['The password field must be at least 8 characters.'], $errors['password']);
    }

    public function testReportsValueAboveMaximumLength(): void
    {
        $errors = (new Validator())->validate(['username' => str_repeat('a', 31)], RegisterFixture::class);

        $this->assertSame(['The username field must be between 3 and 30 characters.'], $errors['username']);
    }

    public function testReportsInvalidUsernameFormat(): void
    {
        $errors = (new Validator())->validate(['username' => 'ana souza!'], RegisterFixture::class);

        $this->assertSame(['The username field format is invalid.'], $errors['username']);
    }

    public function testRejectsUsernameWithTrailingNewline(): void
    {
        $errors = (new Validator())->validate(['username' => "ana_souza\n"], RegisterFixture::class);

        $this->assertSame(['The username field format is invalid.'], $errors['username']);
    }

    public function testReportsValueOutsideAllowedList(): void
    {
        $errors = (new Validator())->validate(['role' => 'superuser'], RegisterFixture::class);

        $this->assertSame(['The selected role is invalid.'], $errors['role']);
    }

    public function testSkipsOptionalRulesOnAbsentField(): void
    {
        $this->assertSame([], (new Validator())->validate([], OptionalEmailFixture::class));
    }

    public function testUsesCustomMessageWhenProvided(): void
    {
        $errors = (new Validator())->validate([], CustomMessageFixture::class);

        $this->assertSame(['Informe o nome.'], $errors['name']);
    }

    public function testValidateOrFailThrowsWithEnvelopeErrors(): void
    {
        try {
            (new Validator())->validateOrFail(['role' => 'ghost'], RegisterFixture::class);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->status());
            $this->assertArrayHasKey('role', $e->errors());
        }
    }

    public function testValidatedReturnsDtoPopulatedWithInput(): void
    {
        $dto = (new Validator())->validated([
            'name' => 'Ana Souza',
            'username' => 'ana_souza',
            'email' => 'ana@example.com',
            'password' => 'secret123',
            'role' => 'admin',
        ], RegisterFixture::class);

        $this->assertInstanceOf(RegisterFixture::class, $dto);
        $this->assertSame('Ana Souza', $dto->name);
        $this->assertSame('ana_souza', $dto->username);
        $this->assertSame('ana@example.com', $dto->email);
        $this->assertSame('secret123', $dto->password);
        $this->assertSame('admin', $dto->role);
    }

    public function testValidatedThrowsOnInvalidInput(): void
    {
        $this->expectException(ValidationException::class);

        (new Validator())->validated([], RegisterFixture::class);
    }

    public function testAcceptsArrayValue(): void
    {
        $this->assertSame([], (new Validator())->validate(['tags' => ['acao', 'romance']], TagsFixture::class));
    }

    public function testReportsNonArrayValue(): void
    {
        $errors = (new Validator())->validate(['tags' => 'acao'], TagsFixture::class);

        $this->assertSame(['The tags field must be an array.'], $errors['tags']);
    }

    public function testSkipsIsArrayRuleOnAbsentField(): void
    {
        $this->assertSame([], (new Validator())->validate([], TagsFixture::class));
    }

    public function testIsArrayUsesCustomMessage(): void
    {
        $errors = (new Validator())->validate(['tags' => 'acao'], CustomArrayFixture::class);

        $this->assertSame(['Informe uma lista de tags.'], $errors['tags']);
    }
}

final class RegisterFixture
{
    #[Required]
    #[Length(1, 120)]
    public string $name = '';

    #[Required]
    #[Length(3, 30)]
    #[Regex('/^[a-zA-Z0-9_.-]+$/D')]
    public string $username = '';

    #[Required]
    #[Email]
    public string $email = '';

    #[Required]
    #[Length(8)]
    public string $password = '';

    #[Required]
    #[In(['user', 'vip', 'suporte', 'moderador', 'admin'])]
    public string $role = '';
}

final class OptionalEmailFixture
{
    #[Email]
    public string $email = '';
}

final class CustomMessageFixture
{
    #[Required(message: 'Informe o nome.')]
    public string $name = '';
}

final class TagsFixture
{
    #[IsArray]
    public array $tags = [];
}

final class CustomArrayFixture
{
    #[IsArray(message: 'Informe uma lista de tags.')]
    public array $tags = [];
}
