<?php

declare(strict_types=1);

namespace nameless\CodeGenerator\Tests\Unit\ValueObjects;

use InvalidArgumentException;
use nameless\CodeGenerator\ValueObjects\FieldDefinition;
use PHPUnit\Framework\TestCase;

class FieldDefinitionTest extends TestCase
{
    public function test_creates_field_definition_with_valid_data(): void
    {
        $field = new FieldDefinition(
            name: 'email',
            type: 'string'
        );

        $this->assertEquals('email', $field->name);
        $this->assertEquals('string', $field->type);
        $this->assertFalse($field->nullable);
    }

    public function test_throws_exception_for_empty_field_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Field name cannot be empty');

        new FieldDefinition(name: '', type: 'string');
    }

    public function test_throws_exception_for_invalid_field_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid field name: 123invalid');

        new FieldDefinition(name: '123invalid', type: 'string');
    }

    public function test_throws_exception_for_unsupported_type(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported field type: unsupported');

        new FieldDefinition(name: 'field', type: 'unsupported');
    }

    public function test_gets_correct_database_type(): void
    {
        $stringField = new FieldDefinition('name', 'string');
        $this->assertEquals('string', $stringField->getDatabaseType());

        $intField = new FieldDefinition('age', 'integer');
        $this->assertEquals('integer', $intField->getDatabaseType());

        $boolField = new FieldDefinition('active', 'boolean');
        $this->assertEquals('boolean', $boolField->getDatabaseType());
    }

    public function test_gets_correct_php_type(): void
    {
        $stringField = new FieldDefinition('name', 'string');
        $this->assertEquals('string', $stringField->getPhpType());

        $intField = new FieldDefinition('age', 'integer');
        $this->assertEquals('int', $intField->getPhpType());

        $boolField = new FieldDefinition('active', 'boolean');
        $this->assertEquals('bool', $boolField->getPhpType());
    }

    public function test_gets_correct_fake_value(): void
    {
        $stringField = new FieldDefinition('name', 'string');
        $this->assertEquals('fake()->word()', $stringField->getFakeValue('Post'));

        $intField = new FieldDefinition('age', 'integer');
        $this->assertEquals('fake()->randomNumber()', $intField->getFakeValue('Post'));

        $uuidField = new FieldDefinition('id', 'uuid');
        $this->assertEquals('fake()->uuid()', $uuidField->getFakeValue('Post'));
    }

    public function test_unique_fields_get_unique_fakes(): void
    {
        $field = new FieldDefinition(name: 'name', type: 'string', unique: true);
        $this->assertEquals('fake()->unique()->word()', $field->getFakeValue('Post'));
    }

    public function test_slug_fields_use_slug_fakes(): void
    {
        $unique = new FieldDefinition(name: 'slug', type: 'string', unique: true);
        $this->assertEquals('fake()->unique()->slug()', $unique->getFakeValue('Post'));

        $plain = new FieldDefinition(name: 'slug', type: 'string');
        $this->assertEquals('fake()->slug()', $plain->getFakeValue('Post'));
    }

    public function test_date_and_time_types_get_their_own_columns(): void
    {
        $this->assertSame('date', (new FieldDefinition('day', 'date'))->getDatabaseType());
        $this->assertSame('time', (new FieldDefinition('starts_at', 'time'))->getDatabaseType());
        $this->assertSame('dateTime', (new FieldDefinition('held_at', 'datetime'))->getDatabaseType());
        $this->assertSame('timestamp', (new FieldDefinition('logged_at', 'timestamp'))->getDatabaseType());
    }

    public function test_date_and_time_fakes_match_their_columns(): void
    {
        $this->assertSame('fake()->date()', (new FieldDefinition('day', 'date'))->getFakeValue('Post'));
        $this->assertSame('fake()->time()', (new FieldDefinition('starts_at', 'time'))->getFakeValue('Post'));
        $this->assertSame("fake()->dateTime()->format('Y-m-d H:i:s')", (new FieldDefinition('held_at', 'datetime'))->getFakeValue('Post'));
    }
}
