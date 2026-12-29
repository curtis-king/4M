<?php

namespace App\Support\Bulk;

/**
 * Assemble plusieurs documents d'impression (vues *.print) en une seule page :
 * styles du premier document, puis le contenu <main class="sheet"> de chacun,
 * séparé par un saut de page. La barre d'outils et les scripts sont retirés.
 */
class PrintBatch
{
    /** @param  array<int, string>  $documents */
    public static function combine(array $documents, bool $autoPrint = true): string
    {
        $styles = [];
        $sheets = [];

        foreach ($documents as $html) {
            if (preg_match_all('#<style[^>]*>.*?</style>#is', $html, $m)) {
                foreach ($m[0] as $style) {
                    $styles[md5($style)] = $style;
                }
            }

            if (preg_match('#<main class="sheet[^"]*">.*</main>#is', $html, $m)) {
                $sheets[] = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $m[0]);
            }
        }

        $count = count($sheets);
        $body = '';
        foreach ($sheets as $i => $sheet) {
            $body .= '<section class="batch-doc">'.$sheet.'</section>';
        }

        $title = $count.' document'.($count > 1 ? 's' : '').' à imprimer';
        $auto = $autoPrint ? "<script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>" : '';

        return '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>'.e($title).'</title>'
            .implode('', $styles)
            .'<style>.batch-doc{break-after:page;page-break-after:always}.batch-doc:last-child{break-after:auto;page-break-after:auto}'
            .'.batch-bar{padding:16px;text-align:center;background:#f3f4f6;font-family:sans-serif}'
            .'.batch-bar button{border:0;border-radius:6px;padding:9px 18px;color:#fff;background:#17854F;font-weight:bold;cursor:pointer}'
            .'@media print{.batch-bar{display:none}}</style></head><body>'
            .'<div class="batch-bar"><button onclick="window.print()">Imprimer les '.$count.' documents</button></div>'
            .$body.$auto.'</body></html>';
    }
}
