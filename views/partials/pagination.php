<?php
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$baseUrl = $baseUrl ?? '';
$queryParams = $queryParams ?? [];

if ($totalPages > 1):
    $buildLink = static function (int $p) use ($baseUrl, $queryParams): string {
        $params = array_merge($queryParams, ['page' => $p]);
        return url($baseUrl) . '?' . http_build_query($params);
    };
?>
<nav class="pagination" aria-label="Paginação">
    <?php if ($page > 1): ?>
        <a class="page-link" href="<?= e($buildLink($page - 1)) ?>">&larr; Anterior</a>
    <?php endif; ?>

    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a class="page-link <?= $i === $page ? 'is-active' : '' ?>" href="<?= e($buildLink($i)) ?>"><?= $i ?></a>
    <?php endfor; ?>

    <?php if ($page < $totalPages): ?>
        <a class="page-link" href="<?= e($buildLink($page + 1)) ?>">Próxima &rarr;</a>
    <?php endif; ?>
</nav>
<?php endif; ?>
