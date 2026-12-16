<?php

declare(strict_types=1);

namespace App\Alert;

/**
 * Corps texte + HTML (mise en forme email-safe) pour l’alerte crédit temps.
 */
final class TimeCreditUsageAlertEmailBuilder
{
    /**
     * @return array{subject: string, text: string, html: string}
     */
    public function build(
        string $entrepriseName,
        string $creditLabel,
        int $usedPercent,
        int $thresholdPercent,
        string $totalLabel,
        string $remainingLabel,
        ?string $creditUrl = null,
        bool $isTest = false,
    ): array {
        $usedPercent = max(0, min(100, $usedPercent));
        $thresholdPercent = max(1, min(100, $thresholdPercent));

        $subject = sprintf(
            '[Extranet 17b] Alerte crédit temps — %s (%d %%)%s',
            $entrepriseName,
            $usedPercent,
            $isTest ? ' [TEST]' : '',
        );

        $textLines = [
            'Bonjour,',
            '',
        ];
        if ($isTest) {
            $textLines[] = '(Email de test)';
            $textLines[] = '';
        }
        $textLines[] = sprintf(
            'Le crédit temps « %s » de %s a atteint %d %% d’utilisation (seuil configuré : %d %%).',
            $creditLabel,
            $entrepriseName,
            $usedPercent,
            $thresholdPercent,
        );
        $textLines[] = '';
        $textLines[] = sprintf('Total alloué : %s', $totalLabel);
        $textLines[] = sprintf('Temps restant : %s', $remainingLabel);
        if ($creditUrl !== null && $creditUrl !== '') {
            $textLines[] = '';
            $textLines[] = sprintf('Consulter le crédit : %s', $creditUrl);
        }
        $textLines[] = '';
        $textLines[] = '— Extranet 17b';

        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $accent = $usedPercent >= 100 ? '#b91c1c' : '#b45309';
        $accentSoft = $usedPercent >= 100 ? '#fef2f2' : '#fffbeb';
        $accentBorder = $usedPercent >= 100 ? '#fecaca' : '#fde68a';
        $barFill = $usedPercent >= 100 ? '#dc2626' : '#d97706';
        $barWidth = max(4, $usedPercent);

        $testBadge = $isTest
            ? '<tr><td style="padding:0 32px 12px 32px;"><span style="display:inline-block;background:#e2e8f0;color:#334155;font-size:11px;font-weight:700;letter-spacing:0.04em;text-transform:uppercase;padding:4px 10px;border-radius:4px;">Email de test</span></td></tr>'
            : '';

        $cta = '';
        if ($creditUrl !== null && $creditUrl !== '') {
            $cta = sprintf(
                '<tr><td style="padding:8px 32px 28px 32px;"><a href="%s" style="display:inline-block;background:#111111;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;padding:12px 22px;border-radius:4px;">Voir le crédit temps</a></td></tr>',
                $e($creditUrl),
            );
        }

        $html = <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$e($subject)}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f1f5f9;padding:24px 12px;">
  <tr>
    <td align="center">
      <table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;width:100%;background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;">
        <tr>
          <td style="background:#111111;padding:20px 32px;">
            <p style="margin:0;font-size:18px;font-weight:700;color:#ffffff;letter-spacing:0.02em;">Extranet 17b</p>
            <p style="margin:6px 0 0 0;font-size:13px;color:#cbd5e1;">Alerte crédit temps</p>
          </td>
        </tr>
        {$testBadge}
        <tr>
          <td style="padding:24px 32px 8px 32px;">
            <p style="margin:0 0 16px 0;font-size:15px;line-height:1.5;color:#334155;">Bonjour,</p>
            <p style="margin:0 0 20px 0;font-size:15px;line-height:1.6;color:#0f172a;">
              Le crédit temps <strong>{$e($creditLabel)}</strong> de <strong>{$e($entrepriseName)}</strong>
              a atteint <strong style="color:{$accent};">{$usedPercent}&nbsp;%</strong> d’utilisation
              (seuil configuré&nbsp;: {$thresholdPercent}&nbsp;%).
            </p>
          </td>
        </tr>
        <tr>
          <td style="padding:0 32px 20px 32px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:{$accentSoft};border:1px solid {$accentBorder};border-radius:6px;">
              <tr>
                <td style="padding:16px 18px;">
                  <p style="margin:0 0 8px 0;font-size:12px;font-weight:700;color:{$accent};text-transform:uppercase;letter-spacing:0.04em;">Utilisation</p>
                  <p style="margin:0 0 10px 0;font-size:28px;font-weight:700;color:{$accent};line-height:1;">{$usedPercent}&nbsp;%</p>
                  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#e2e8f0;border-radius:999px;height:10px;">
                    <tr>
                      <td style="width:{$barWidth}%;background:{$barFill};border-radius:999px;height:10px;font-size:0;line-height:0;">&nbsp;</td>
                      <td style="font-size:0;line-height:0;">&nbsp;</td>
                    </tr>
                  </table>
                </td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td style="padding:0 32px 8px 32px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
              <tr>
                <td width="50%" valign="top" style="padding:0 8px 12px 0;">
                  <p style="margin:0 0 4px 0;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:0.03em;">Total alloué</p>
                  <p style="margin:0;font-size:16px;font-weight:700;color:#0f172a;">{$e($totalLabel)}</p>
                </td>
                <td width="50%" valign="top" style="padding:0 0 12px 8px;">
                  <p style="margin:0 0 4px 0;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:0.03em;">Temps restant</p>
                  <p style="margin:0;font-size:16px;font-weight:700;color:#0f172a;">{$e($remainingLabel)}</p>
                </td>
              </tr>
            </table>
          </td>
        </tr>
        {$cta}
        <tr>
          <td style="padding:0 32px 28px 32px;border-top:1px solid #e2e8f0;">
            <p style="margin:20px 0 0 0;font-size:12px;line-height:1.5;color:#94a3b8;">Cet email a été envoyé automatiquement par l’extranet 17b.</p>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
HTML;

        return [
            'subject' => $subject,
            'text' => implode("\n", $textLines),
            'html' => $html,
        ];
    }
}
