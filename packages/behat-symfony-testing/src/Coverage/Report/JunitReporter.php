<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Report;

/** @internal */
final readonly class JunitReporter
{
    /** One test case per inventory item, failing when no scenario exercises it, and one skipped case per unmatched call, which is worth a look but does not fail the run. */
    public function render(CoverageDocument $document): string
    {
        $xml = new \DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = true;
        $suite = $xml->createElement('testsuite');
        $xml->appendChild($xml->createElement('testsuites'))->appendChild($suite);

        foreach ($document->items as $item) {
            $case = $this->testCase($xml, $suite, $document->kind, $item->id);
            if (!$item->covered()) {
                $this->failure($xml, $case, 'coverage', sprintf('No scenario exercises %s.', $item->id));
            }
        }
        foreach ($document->unmatched as $call) {
            $case = $this->testCase($xml, $suite, $document->kind.'.unmatched', $call->site->file.':'.$call->site->line);
            $skipped = $xml->createElement('skipped');
            $skipped->setAttribute('message', sprintf('The call %s matches nothing in the inventory.', $call->label ?? '(unnamed)'));
            $case->appendChild($skipped);
        }

        $suite->setAttribute('name', $document->kind);
        $suite->setAttribute('tests', (string) $suite->childNodes->length);
        $suite->setAttribute('failures', (string) $xml->getElementsByTagName('failure')->length);
        $suite->setAttribute('skipped', (string) $xml->getElementsByTagName('skipped')->length);

        return (string) $xml->saveXML();
    }

    private function testCase(\DOMDocument $xml, \DOMElement $suite, string $class, string $name): \DOMElement
    {
        $case = $xml->createElement('testcase');
        $case->setAttribute('classname', $class);
        $case->setAttribute('name', $name);

        return $suite->appendChild($case);
    }

    private function failure(\DOMDocument $xml, \DOMElement $case, string $type, string $message): void
    {
        $failure = $xml->createElement('failure');
        $failure->setAttribute('type', $type);
        $failure->setAttribute('message', $message);
        $case->appendChild($failure);
    }
}
