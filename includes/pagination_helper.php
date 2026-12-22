<?php
declare(strict_types=1);

/**
 * Reusable Server-Side Pagination Bar Renderer for PYQLAB.
 * Matches the rounded card UI and forest-green / saffron-orange admin theme.
 */

if (!function_exists('renderPhpPaginationBar')) {
    function renderPhpPaginationBar(
        int $page,
        int $perPage,
        int $total,
        array $queryParams = [],
        string $pageParam = 'page',
        string $limitParam = 'limit'
    ): string {
        if ($total <= 10) {
            return '';
        }

        $allowedLimits = [10, 20, 50, 100];
        if (!in_array($perPage, $allowedLimits, true)) {
            $perPage = 10;
        }

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $totalPages);
        $start = (($page - 1) * $perPage) + 1;
        $end = min($total, $page * $perPage);

        $buildUrl = static function (int $targetPage, int $targetLimit) use ($queryParams, $pageParam, $limitParam): string {
            $params = $queryParams;
            $params[$pageParam] = $targetPage;
            $params[$limitParam] = $targetLimit;
            return '?' . http_build_query($params);
        };

        $pages = [];
        for ($p = 1; $p <= $totalPages; $p++) {
            if ($p === 1 || $p === $totalPages || abs($p - $page) <= 1) {
                $pages[] = $p;
            } elseif (end($pages) !== '...') {
                $pages[] = '...';
            }
        }

        ob_start();
        ?>
        <div class="pyqlab-server-pagination flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-4 py-3 text-xs">
          <div class="flex flex-wrap items-center gap-3">
            <span class="font-semibold text-slate-600">
              Showing <?= number_format($start) ?>&ndash;<?= number_format($end) ?> of <?= number_format($total) ?> entries
            </span>
            <label class="inline-flex items-center gap-1.5 font-semibold text-slate-600">
              <span>Rows per page:</span>
              <select onchange="window.location.href=this.value"
                      class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs font-bold text-[#064E3B] outline-none focus:border-[#064E3B]">
                <?php foreach ($allowedLimits as $lim): ?>
                  <option value="<?= htmlspecialchars($buildUrl(1, $lim), ENT_QUOTES, 'UTF-8') ?>" <?= $perPage === $lim ? 'selected' : '' ?>>
                    <?= $lim ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
          </div>
          <div class="flex flex-wrap items-center gap-1">
            <?php if ($page > 1): ?>
              <a href="<?= htmlspecialchars($buildUrl($page - 1, $perPage), ENT_QUOTES, 'UTF-8') ?>"
                 class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-[#064E3B] transition hover:bg-emerald-50">&larr; Previous</a>
            <?php else: ?>
              <span class="cursor-not-allowed rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-[#064E3B] opacity-40">&larr; Previous</span>
            <?php endif; ?>

            <?php foreach ($pages as $p): ?>
              <?php if ($p === '...'): ?>
                <span class="px-2 py-1 text-xs font-bold text-slate-400">...</span>
              <?php elseif ((int) $p === $page): ?>
                <span aria-current="page" class="rounded-lg bg-[#F97316] px-3 py-1.5 text-xs font-extrabold text-white shadow-2xs"><?= $p ?></span>
              <?php else: ?>
                <a href="<?= htmlspecialchars($buildUrl((int) $p, $perPage), ENT_QUOTES, 'UTF-8') ?>"
                   class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-[#064E3B] transition hover:bg-emerald-50"><?= $p ?></a>
              <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($page < $totalPages): ?>
              <a href="<?= htmlspecialchars($buildUrl($page + 1, $perPage), ENT_QUOTES, 'UTF-8') ?>"
                 class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-[#064E3B] transition hover:bg-emerald-50">Next &rarr;</a>
            <?php else: ?>
              <span class="cursor-not-allowed rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-[#064E3B] opacity-40">Next &rarr;</span>
            <?php endif; ?>
          </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
