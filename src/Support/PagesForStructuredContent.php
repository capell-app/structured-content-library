<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Support;

use Capell\Admin\Support\PageUrlPresenter;
use Capell\Core\Models\Layout;
use Capell\Core\Models\Page;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\Core\Support\Publishing\PageReviewGuard;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;

/**
 * The pages the signed-in person may put reusable content on. It writes the page's layout where visitors see it, so the
 * rules are those of the Layout Builder: the right to change the page's layout, and no change that would have to wait
 * for somebody else's approval.
 */
final class PagesForStructuredContent
{
    private const int ROWS_READ = 200;

    /** @return array<int, string> */
    public static function options(string $search = ''): array
    {
        $options = [];

        $pages = self::pages()
            ->whereNotNull('layout_id')
            ->when($search !== '', static fn (Builder $query): Builder => $query->whereLike('name', '%' . $search . '%'))
            ->with(['blueprint', 'site', 'pageUrl.siteDomain'])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::ROWS_READ)
            ->get();

        $answers = [];

        foreach ($pages as $page) {
            if (self::canTakeContent($page, $answers)) {
                $options[$page->id] = self::label($page);
            }
        }

        return $options;
    }

    public static function find(int $pageId): ?Page
    {
        $page = self::pages()->find($pageId);

        return $page instanceof Page && self::canTakeContent($page) ? $page : null;
    }

    public static function label(Page $page): string
    {
        // Two pages may share a name, also on two sites, so the address tells them apart.
        $address = PageUrlPresenter::fullUrl($page->pageUrl);

        return $address === null ? $page->name : $page->name . ' (' . preg_replace('#^https?://#', '', $address) . ')';
    }

    /** @return Builder<Page> */
    private static function pages(): Builder
    {
        return SiteAccess::current()->query(Page::class)->with(['layout' => static function (Relation $layout): void {
            $layout->withCount('pages');
        }]);
    }

    /**
     * Pages of one site and type that visitors see alike have the same rights, and so have the copies made for one site, so
     * a list asks once for all of them. The page that is chosen in the end is asked about itself.
     *
     * @param  array<string, bool>  $answers  what this list has asked so far
     */
    private static function canTakeContent(Page $page, array &$answers = []): bool
    {
        $actor = Filament::auth()->user();
        $layout = $page->layout;

        if (! $actor instanceof Authenticatable || ! $layout instanceof Layout || PageReviewGuard::isStagedCopy($page)) {
            return false;
        }

        if (data_get($layout->admin, 'disable_layout_builder') === true) {
            return false;
        }

        $gate = Gate::forUser($actor);
        // A layout that other pages use is copied first, and the copy is a new layout of this page's site.
        $isCopied = $layout->default || $layout->getAttribute('pages_count') > 1;
        $copiesShared = $isCopied && $layout->site_id === null;
        $visitorsSeeIt = PageReviewGuard::requiresReview(null, $page, includingStagedCopies: true);

        $pageQuestion = implode('|', ['page', $page->site_id, $page->blueprint_id, $visitorsSeeIt ? 'seen' : 'unseen']);
        $layoutQuestion = match (true) {
            $copiesShared => 'layout of site ' . $page->site_id,
            $layout->site_id !== null => 'layout of site ' . $layout->site_id,
            default => 'layout ' . $layout->id,
        };

        return ($answers[$pageQuestion] ??= $gate->allows('editLayout', $page) && ! PageReviewGuard::requiresReview($actor, $page, includingStagedCopies: true))
            && ($answers[$layoutQuestion] ??= $gate->allows('editLayout', $copiesShared ? $layout->replicateQuietly()->forceFill(['site_id' => $page->site_id]) : $layout))
            && (! $isCopied || ($answers['new layout'] ??= $gate->allows('create', Layout::class)));
    }
}
