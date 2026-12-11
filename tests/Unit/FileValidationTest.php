<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Http\UploadedFile;
use River\Core\Testing\Upload;
use River\Core\Validation\Validator;

class FileValidationTest extends TestCase
{
    private function errors(array $data, array $rules, array $messages = []): array
    {
        return (new Validator($data, $rules, $messages))->errors();
    }

    private function passes(mixed $value, string $rule): bool
    {
        return $this->errors(['f' => $value], ['f' => $rule]) === [];
    }

    public function testFileRule(): void
    {
        $this->assertTrue($this->passes(Upload::text(), 'file'));
        $this->assertFalse($this->passes('a string', 'file'));
        $this->assertFalse($this->passes(['x'], 'file'));

        $broken = new UploadedFile('/x', 'a.txt', null, UPLOAD_ERR_INI_SIZE, null, true);
        $this->assertSame(['f' => ['The f must be a file that uploaded successfully.']], $this->errors(['f' => $broken], ['f' => 'file']));
    }

    public function testRequiredFileIsMissingWhenNothingWasChosen(): void
    {
        $this->assertArrayHasKey('f', $this->errors([], ['f' => 'required|file']));
        $this->assertSame([], $this->errors([], ['f' => 'nullable|file']));
        $this->assertSame([], $this->errors([], ['f' => 'file']), 'neobavezno polje bez fajla se preskače');
    }

    public function testImageRule(): void
    {
        $this->assertTrue($this->passes(Upload::image('a.png'), 'image'));
        $this->assertTrue($this->passes(Upload::image('renamed.txt'), 'image'), 'ime ne odlučuje, sadržaj da');
        $this->assertFalse($this->passes(Upload::text('fake.png', 'not an image'), 'image'));
        $this->assertFalse($this->passes(Upload::pdf(), 'image'));
        $this->assertFalse($this->passes(Upload::make('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml'), 'image'));
        $this->assertFalse($this->passes('a string', 'image'));
    }

    public function testMimesRuleChecksTheContent(): void
    {
        $this->assertTrue($this->passes(Upload::pdf('x.pdf'), 'mimes:pdf'));
        $this->assertTrue($this->passes(Upload::pdf('x.bin'), 'mimes:pdf,png'));
        $this->assertTrue($this->passes(Upload::image(), 'mimes:png,jpg'));
        $this->assertTrue($this->passes(Upload::text('a.txt', 'plain'), 'mimes:txt'));

        $this->assertFalse($this->passes(Upload::text('fake.pdf', 'just text'), 'mimes:pdf'), 'tekst preimenovan u pdf');
        $this->assertFalse($this->passes(Upload::image(), 'mimes:pdf'));
        $this->assertFalse($this->passes(Upload::image(), 'mimes:unknownext'));
        $this->assertFalse($this->passes(Upload::image(), 'mimes:'));
        $this->assertFalse($this->passes('a string', 'mimes:pdf'));

        $this->assertSame(['f' => ['The f must be a file of type: pdf, png.']], $this->errors(['f' => Upload::text('a.txt', 'x')], ['f' => 'mimes:pdf,png']));
    }

    public function testMimetypesRule(): void
    {
        $this->assertTrue($this->passes(Upload::image(), 'mimetypes:image/png,application/pdf'));
        $this->assertFalse($this->passes(Upload::image(), 'mimetypes:application/pdf'));
        $this->assertFalse($this->passes(Upload::text('a.png', 'x'), 'mimetypes:image/png'));
    }

    public function testSizeRulesUseKilobytes(): void
    {
        $this->assertTrue($this->passes(Upload::text('a.txt', 'x', 10), 'file|max:10'));
        $this->assertFalse($this->passes(Upload::text('a.txt', 'x', 11), 'file|max:10'));
        $this->assertTrue($this->passes(Upload::text('a.txt', 'x', 5), 'file|min:5'));
        $this->assertFalse($this->passes(Upload::text('a.txt', 'x', 4), 'file|min:5'));
        $this->assertTrue($this->passes(Upload::text('a.txt', 'x', 5), 'file|between:4,6'));
        $this->assertFalse($this->passes(Upload::text('a.txt', 'x', 7), 'file|between:4,6'));
        $this->assertTrue($this->passes(Upload::text('a.txt', 'x', 3), 'file|size:3'));
        $this->assertFalse($this->passes(Upload::text('a.txt', 'x', 4), 'file|size:3'));
    }

    public function testFileSizeMessagesTalkAboutKilobytes(): void
    {
        $big = Upload::text('a.txt', 'x', 20);

        $this->assertSame(['f' => ['The f must not be greater than 10 kilobytes.']], $this->errors(['f' => $big], ['f' => 'file|max:10']));
        $this->assertSame(['f' => ['The f must be at least 30 kilobytes.']], $this->errors(['f' => $big], ['f' => 'file|min:30']));
        $this->assertSame(['f' => ['The f must be between 1 and 5 kilobytes.']], $this->errors(['f' => $big], ['f' => 'file|between:1,5']));
        $this->assertSame(['f' => ['The f must be 3 kilobytes.']], $this->errors(['f' => $big], ['f' => 'file|size:3']));
    }

    public function testRulesCanBeCombined(): void
    {
        $rules = ['f' => 'required|image|max:5'];

        $this->assertSame([], $this->errors(['f' => Upload::image('a.png', 1)], $rules));
        $this->assertArrayHasKey('f', $this->errors(['f' => Upload::image('a.png', 6)], $rules));
        $this->assertArrayHasKey('f', $this->errors(['f' => Upload::pdf()], $rules));
    }

    public function testAFailedUploadIsReportedAsFileError(): void
    {
        $tooBig = new UploadedFile('', 'big.pdf', null, UPLOAD_ERR_INI_SIZE, null, true);

        $errors = $this->errors(['f' => $tooBig], ['f' => 'required|file|max:5000']);

        $this->assertArrayHasKey('f', $errors);
    }

    public function testCustomMessagesWork(): void
    {
        $errors = $this->errors(['f' => Upload::pdf()], ['f' => 'image'], ['f.image' => 'Samo slike.']);

        $this->assertSame(['f' => ['Samo slike.']], $errors);
    }

    public function testWildcardRulesApplyToEveryItemOfAnArray(): void
    {
        $data = ['docs' => [Upload::text('a.txt', 'a', 1), Upload::text('b.txt', 'b', 20), Upload::pdf()]];

        $errors = $this->errors($data, ['docs' => 'required|array', 'docs.*' => 'file|max:10']);

        $this->assertSame(['docs.1'], array_keys($errors));
    }

    public function testWildcardWorksForPlainValuesAndEmptyArrays(): void
    {
        $this->assertSame([], $this->errors(['tags' => ['a', 'b']], ['tags.*' => 'string|max:3']));
        $this->assertSame(['tags.1'], array_keys($this->errors(['tags' => ['a', 'toolong']], ['tags.*' => 'string|max:3'])));
        $this->assertSame([], $this->errors(['tags' => []], ['tags.*' => 'required']));
        $this->assertSame([], $this->errors([], ['tags.*' => 'required']));
    }

    public function testDottedFieldsReadNestedData(): void
    {
        $this->assertSame([], $this->errors(['user' => ['name' => 'Saud']], ['user.name' => 'required|string']));
        $this->assertSame(['user.name'], array_keys($this->errors(['user' => []], ['user.name' => 'required'])));
    }
}
