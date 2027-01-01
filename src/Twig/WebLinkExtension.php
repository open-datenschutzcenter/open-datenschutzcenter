<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class WebLinkExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [new TwigFilter('web_link', $this->webLink(...))];
    }

    /** Makes sure that an address entered by a user opens a website and never runs a script. */
    public function webLink(?string $address): string
    {
        $address = trim((string)$address);

        // A single slash at the start is a page of this installation.
        return preg_match('~^(https?://|/(?![/\\\\]))~i', $address) ? $address : 'https://' . $address;
    }
}
