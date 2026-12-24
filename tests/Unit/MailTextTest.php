<?php

namespace Tests\Unit;

use App\Services\Messaging\Email\MailText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What the inbox shows of an email. */
class MailTextTest extends TestCase
{
    public static function answers(): array
    {
        return [
            'Gmail' => ["Yes, 12 April is fine for us.\n\nRitu\n\nOn Wed, 10 Feb 2027 at 10:00, DASU Holidays <hello@dasu.example> wrote:\n\n> Dear Ritu,\n> is 12 April fine?\n"],
            'Gmail, with the line broken' => ["Yes, 12 April is fine for us.\n\nRitu\n\nOn Wed, 10 Feb 2027 at 10:00, DASU Holidays Private Limited\n<hello@dasu.example>\nwrote:\n\n> Dear Ritu,\n"],
            'Gmail in Hindi' => ["Yes, 12 April is fine for us.\n\nRitu\n\nबुध, 10 फ़र॰ 2027 को 10:00 am बजे को DASU Holidays <hello@dasu.example> ने लिखा:\n\n> Dear Ritu,\n"],
            'Outlook' => ["Yes, 12 April is fine for us.\n\nRitu\n\n________________________________\nFrom: DASU Holidays <hello@dasu.example>\nSent: Wednesday, February 10, 2027 10:00 AM\nTo: Ritu Agarwal\nSubject: Your trip\n\nDear Ritu, is 12 April fine?"],
            'Outlook, old' => ["Yes, 12 April is fine for us.\r\n\r\nRitu\r\n\r\n-----Original Message-----\r\nFrom: DASU Holidays\r\nDear Ritu"],
            'Phone' => ["Yes, 12 April is fine for us.\n\nRitu\n\nOn 10 Feb 2027, at 10:00 AM, DASU Holidays <hello@dasu.example> wrote:\n\n﻿Dear Ritu, is 12 April fine?"],
        ];
    }

    #[DataProvider('answers')]
    public function test_the_mail_they_answer_is_left_out(string $text): void
    {
        $answer = MailText::answer(MailText::whole($text, null), 'Re: Your trip');
        $this->assertSame("Yes, 12 April is fine for us.\n\nRitu", rtrim($answer, "_\n"));
    }

    public function test_answers_between_our_lines_are_kept_with_the_questions(): void
    {
        $text = "Please see below.\n\nOn Wed, 10 Feb 2027 at 10:00, DASU <hello@dasu.example> wrote:\n\n> How many people?\n\nFour adults.\n\n> Which hotel?\n\nFour stars.\n";
        $this->assertStringContainsString("> Which hotel?\n\nFour stars.", MailText::answer(MailText::whole($text, null), 'Re: Your trip'));
    }

    public function test_a_forwarded_mail_is_kept(): void
    {
        $text = "This is our flight.\n\n---------- Forwarded message ---------\nFrom: Airline <tickets@airline.example>\nDate: Tue, 9 Feb 2027\nSubject: Your ticket\nTo: Ritu\n\nDEL to PBH, 11 April, 06:45";
        $this->assertStringContainsString('DEL to PBH', MailText::answer(MailText::whole($text, null), 'Fwd: Your ticket'));
        $this->assertStringContainsString('DEL to PBH', MailText::answer(MailText::whole($text, null), 'Our flight'));
    }

    public function test_a_mail_with_only_a_quote_is_not_shown_empty(): void
    {
        $this->assertStringContainsString('Dear Ritu', MailText::answer("On Wed, 10 Feb 2027, DASU <hello@dasu.example> wrote:\n> Dear Ritu", 'Re: Your trip'));
    }

    public function test_ordinary_sentences_are_not_mistaken_for_an_older_mail(): void
    {
        $text = "From: Delhi\nTo: Paro\nWe are 4 people:\n- 2 adults\n- 2 children\n\nOn Monday my husband wrote you already.";
        $this->assertSame($text, MailText::answer(MailText::whole($text, null), 'Bhutan'));
    }

    public function test_broken_lines_are_put_back_together(): void
    {
        $text = "Hello, we are planning a trip to Bhutan in the first week of April for four\nadults and two children. Is that possible?\nRitu Agarwal\nDelhi";
        $this->assertSame("Hello, we are planning a trip to Bhutan in the first week of April for four adults and two children. Is that possible?\nRitu Agarwal\nDelhi", MailText::whole($text, null));
    }

    public function test_a_mail_with_layout_only_becomes_plain_words(): void
    {
        $html = '<html><head><title>x</title><style>p{color:red}</style></head><body><p>Hello&nbsp;DASU,</p><p>we would like:<ul><li>Paro &amp; Thimphu</li><li>4 nights</li></ul></p><div>Ritu<br>Delhi</div><script>alert(1)</script></body></html>';
        $this->assertSame("Hello DASU,\nwe would like:\n- Paro & Thimphu\n\n- 4 nights\n\nRitu\nDelhi", MailText::whole(null, $html));
    }

    public function test_strange_bytes_do_no_harm(): void
    {
        $this->assertSame('Caf? in Paro', MailText::whole("Caf\xE9 in\u{200B} Paro\0", null));
    }
}
