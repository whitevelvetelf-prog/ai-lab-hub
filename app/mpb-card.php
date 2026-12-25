<?php

/**
 * AI LAB HUB — картка оголошення дошки (marketplace.php, marketplace-favorites.php, «інші оголошення продавця»).
 * Матеріал платформи (section='solution', post_form='') — та сама картка: обкладинка з cover_image (якщо її немає —
 * без порожнього прямокутника-заглушки), позначка «Від AI LAB HUB», ціна «Безкоштовно», без локації.
 * Оголошення користувача в блоці «Готові рішення» (post_form='ad') — звичайна картка оголошення з позначкою «Від автора».
 *
 * Партіал: перед підключенням задати $card — рядок із mpb_search()/mpb_seller_other() (див. app/marketplace-board.php).
 * Контактів у $card немає за побудовою. Стилі: public/assets/css/mp-public.css.
 */

$cardId = (int) $card['id'];
$cardUrl = 'marketplace-offer.php?id=' . $cardId;
$cardIsSolution = ($card['section'] ?? '') === 'solution' && ($card['post_form'] ?? '') !== 'ad';
$cardIsAuthorSolution = ($card['section'] ?? '') === 'solution' && !$cardIsSolution;
$cardThumb = $cardIsSolution
    ? mp_cover_url($card['cover_image'] ?? null)
    : (!empty($card['cover_thumb']) ? mpb_photo_url((string) $card['cover_thumb']) : null);
$cardFallback = (string) ($card['text_lang'] ?? '') !== current_lang();
// Етап 6: місце з довідника мовою інтерфейсу, формат і відстань (якщо пошук за місцем); інакше — старий підпис.
$cardLoc = $cardIsSolution ? ''
    : (isset($card['work_format'], $pdo) && $pdo instanceof PDO
        ? mpg_location_label($pdo, $card, current_lang(), isset($card['distance_km']) ? (float) $card['distance_km'] : null, (string) ($filters['units'] ?? 'km'))
        : mpb_location_label($card));
$cardPrice = mpb_price_label($card);   // '' — ціну не вказано
$cardDate = !empty($card['published_at']) ? date('d.m.Y', (int) strtotime((string) $card['published_at'])) : '';
?>
<article class="mp-card mp-card--ad<?= $cardIsSolution ? ' mp-card--solution' : '' ?>">
    <?php if ($cardThumb !== null): ?>
        <a href="<?= mp_e($cardUrl) ?>" tabindex="-1" aria-hidden="true"><img class="mp-card__cover" src="<?= mp_e($cardThumb) ?>" alt="" loading="lazy"></a>
    <?php elseif (!$cardIsSolution):
        // Без фото — обкладинка категорії: градієнт (колір від категорії), її піктограма Lucide і назва (не сірий порожній прямокутник).
        $cardCat = $card['categories'][0] ?? null;
        $cardIcon = preg_match('/^[a-z0-9-]{1,40}$/', (string) ($cardCat['icon'] ?? '')) === 1 ? (string) $cardCat['icon'] : 'image';
        $cardPlatform = (int) ($card['seller_is_platform'] ?? 0) === 1;   // оголошення платформи — логотип AI LAB HUB у фірмовому синьому
        $cardHue = $cardPlatform ? 0 : ((int) ($cardCat['id'] ?? $cardId)) % 6;
        $GLOBALS['mp_need_lucide'] = true; ?>
        <a class="mp-card__cover mp-card__cover--art mp-card__cover--h<?= $cardHue ?>" href="<?= mp_e($cardUrl) ?>" tabindex="-1" aria-hidden="true">
            <?php if ($cardPlatform): ?>
                <span class="mp-card__art-icon mp-card__art-icon--logo"><img src="/logo.png" alt="" width="44" height="44" loading="lazy"></span>
                <span class="mp-card__art-label">AI LAB HUB</span>
            <?php else: ?>
                <span class="mp-card__art-icon"><i data-lucide="<?= mp_e($cardIcon) ?>"></i></span>
                <?php if ($cardCat !== null): ?><span class="mp-card__art-label"><?= mp_e($cardCat['name']) ?></span><?php endif; ?>
            <?php endif; ?>
        </a>
    <?php endif; ?>
    <?php // Порядок — як у формі подачі: назва, короткий опис, ціна, місто; усе, крім назви, одним стилем (.mp-card__info). ?>
    <?php if ($cardIsSolution || (int) ($card['seller_is_platform'] ?? 0) === 1): ?>
        <p class="mp-card__tag"><span class="mp-card__tag--platform"><?= mp_e(t('mpt_from_platform')) ?></span></p>
    <?php elseif ($cardIsAuthorSolution): ?>
        <p class="mp-card__tag"><span class="mp-card__tag--author"><?= mp_e(t('mpt_from_author')) ?></span></p>
    <?php endif; ?>
    <h3 class="mp-card__name"><a href="<?= mp_e($cardUrl) ?>"><?= mp_e($card['title']) ?></a></h3>
    <?php if (!empty($card['short_desc'])): ?>
        <?= lang_only_note((string) ($card['text_lang'] ?? '')) ?>
        <p class="mp-card__desc mp-card__info"<?= $cardFallback ? ' lang="' . mp_e($card['text_lang']) . '"' : '' ?>><?= mp_e($card['short_desc']) ?></p>
    <?php endif; ?>
    <?php if ($cardPrice !== ''): ?>
        <p class="mp-card__price mp-card__info"><?= mp_e($cardPrice) ?></p>
    <?php endif; ?>
    <div class="mp-card__meta mp-card__info">
        <?php if ($cardLoc !== ''): ?><span><?= mp_e($cardLoc) ?></span><?php endif; ?>
        <?php if ($cardDate !== ''): ?><span><?= mp_e($cardDate) ?></span><?php endif; ?>
    </div>
</article>
