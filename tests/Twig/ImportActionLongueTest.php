<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** Le contenu d'un composant (<twig:Carte>…</twig:Carte>) ne voit pas les macros importées en haut du gabarit : la page tomberait en erreur 500. */
final class ImportActionLongueTest extends TestCase
{
    private const REPERES = '~<twig:[\w:]+(?:"[^"]*"|[^>"])*?(?<ferme>/?)>|(?<fin></twig:[\w:]+>)|(?<import>\{% import [^%]*as al %\})|(?<appel>\bal\.\w+\()~';

    public function testChaqueComposantQuiUtiliseUneActionLongueLImporteLuiMeme(): void
    {
        $fautes = [];
        foreach ((new Finder())->files()->in(dirname(__DIR__, 2).'/templates')->name('*.twig') as $gabarit) {
            $source = (string) preg_replace('~\{#.*?#\}~s', '', $gabarit->getContents());
            if ($this->appelsSansImport($source) > 0) {
                $fautes[] = $gabarit->getRelativePathname();
            }
        }

        self::assertSame([], $fautes);
    }

    public function testUnAppelSansImportDansUnComposantEstRepere(): void
    {
        $import = "{% import 'x' as al %}";

        self::assertSame(1, $this->appelsSansImport($import.'<twig:Carte>{{ al.attributs() }}</twig:Carte>'));
        self::assertSame(0, $this->appelsSansImport('<twig:Carte>'.$import.'{{ al.attributs() }}</twig:Carte>'));
        self::assertSame(0, $this->appelsSansImport($import.'<twig:Badge couleur="bleu" />{{ al.attributs() }}'));
    }

    private function appelsSansImport(string $source): int
    {
        preg_match_all(self::REPERES, $source, $reperes, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $importes = []; // un booléen par composant ouvert : a-t-il son propre import ?
        $appels = 0;
        foreach ($reperes as $repere) {
            $dernier = array_key_last($importes);
            if (null !== $repere['fin']) {
                array_pop($importes);
            } elseif (null !== $repere['import']) {
                if (null !== $dernier) {
                    $importes[$dernier] = true;
                }
            } elseif (null !== $repere['appel']) {
                $appels += null !== $dernier && !$importes[$dernier] ? 1 : 0;
            } elseif ('' === $repere['ferme']) {
                $importes[] = false;
            }
        }

        return $appels;
    }
}
