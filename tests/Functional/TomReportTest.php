<?php

namespace App\Tests\Functional;

use App\Entity\Tom;
use Symfony\Component\DomCrawler\Crawler;

class TomReportTest extends FunctionalTestCase
{
    private const SECTIONS = [
        'pseudo' => 'tomPseudo',
        'entryControl' => 'tomZutrittskontrolle',
        'entranceControl' => 'tomZugangskontrolle',
        'accessControl' => 'tomZugriffskontrolle',
        'userControl' => 'tomBenutzerkontrolle',
        'saveControl' => 'tomSpeicherkontrolle',
        'separability' => 'tomTrennbarkeit',
        'dataIntegrity' => 'tomDatenintegritaet',
        'transportControl' => 'tomTransportkontrolle',
        'transmissionControl' => 'tomUebertragungskontrolle',
        'inputControl' => 'tomEingabekontrolle',
        'reliability' => 'tomZuverlaessigkeit',
        'requestControl' => 'tomAuftragskontrolle',
        'availabilityControl' => 'tomVerfuegbarkeitskontrolle',
        'recoverability' => 'tomWiederherstellbarkeit',
        'evaluation' => 'tomAudit',
    ];

    public function testEveryMeasureIsPrintedBelowItsOwnHeading(): void
    {
        $team = $this->fixtures->team('Alpha');
        $user = $this->fixtures->user('tom@example.org', $team, true);
        $values = ['team' => $team, 'user' => $user, 'activ' => true, 'titel' => 'TOM'];
        foreach (self::SECTIONS as $field) {
            $values[$field] = 'Wert ' . $field;
        }
        $tom = $this->fixtures->create(Tom::class, $values);

        $container = static::getContainer();
        $html = $container->get('twig')->render('bericht/berichtTom.html.twig', ['datenAll' => [$tom], 'titel' => 'TOM', 'team' => $team]);
        $translator = $container->get('translator');

        $printed = [];
        $heading = '';
        foreach ((new Crawler($html))->filter('h3, h4, ul') as $node) {
            $text = trim($node->textContent);
            if ($node->nodeName !== 'ul') {
                $heading = $text !== '---' ? $text : $heading;
            } else {
                $printed[$heading] = $text;
            }
        }

        $expected = [];
        foreach (self::SECTIONS as $section => $field) {
            $expected[trim($translator->trans("lawParagraph.$section.title", domain: 'tom'))] = 'Wert ' . $field;
        }
        self::assertSame($expected, $printed);
    }
}
