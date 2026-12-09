<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Coverage\Report;

final readonly class JunitReporter
{
    /** One test case per inventory item, failing when no scenario exercises it, and one failing case per unmatched call. */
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
            $this->failure($xml, $case, 'unmatched', sprintf('The call %s matches nothing in the inventory.', $call->label ?? '(unnamed)'));
        }

        $suite->setAttribute('name', $document->kind);
        $suite->setAttribute('tests', (string) $suite->childNodes->length);
        $suite->setAttribute('failures', (string) $xml->getElementsByTagName('failure')->length);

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
