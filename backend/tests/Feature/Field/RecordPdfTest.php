<?php

namespace Tests\Feature\Field;

use App\Services\Field\FieldRecordPdf;

class RecordPdfTest extends FieldTestCase
{
    public function test_the_field_record_as_pdf(): void
    {
        $this->saved($this->item('note', ['kind' => 'note', 'body' => 'পানি ঘোলা', 'choices' => ['weather' => ['rain']]]));
        $this->signed();
        $this->ask('GET', "/visits/{$this->visitId}/field-record/pdf")->assertNotFound();
        $this->ask('POST', "/visits/{$this->visitId}/field-record/pdf")->assertStatus(202);
        $this->assertSame('completed', $this->visit()->record_pdf_status);
        $file = $this->ask('GET', "/visits/{$this->visitId}/field-record/pdf")->assertOk()->streamedContent();
        $this->assertStringStartsWith('%PDF-', $file);
        $text = json_encode(app(FieldRecordPdf::class)->content($this->visit(), $this->manager), JSON_UNESCAPED_UNICODE);
        foreach (['R. Researcher, collector', 'পানি ঘোলা', 'Received by the server', 'It is not a certified electronic signature', 'SHA-256'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
    }
}
