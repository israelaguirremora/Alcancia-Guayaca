import { Head, router, usePage } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    ChevronDown,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import type { KeyboardEvent, ReactNode } from 'react';
import { useRef, useState } from 'react';
import {
    ArchiveCategoryDialog,
    CreateCategoryDialog,
    DeleteCategoryDialog,
    RenameCategoryDialog,
} from '@/components/finance/category-dialogs';
import { FormError, formErrors } from '@/components/finance/form-fields';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { unarchive } from '@/routes/categories';
import type {
    CategoryChild,
    CategoryKindValue,
    CategoryRow,
} from '@/types/finance';

type KindOption = { value: CategoryKindValue; label: string; singular: string };

type Props = {
    categories: CategoryRow[];
    kinds: KindOption[];
};

type ArchiveTarget = { category: CategoryChild; activeChildren: number };

/**
 * Disclosure for the subcategories of a parent card (closed by default):
 * a native button with aria-expanded and aria-controls.
 */
function SubcategoryToggle({
    id,
    count,
    children,
}: {
    id: string;
    count: number;
    children: ReactNode;
}) {
    const [open, setOpen] = useState(false);

    return (
        <div className="grid gap-3">
            <button
                type="button"
                aria-expanded={open}
                aria-controls={id}
                onClick={() => setOpen((value) => !value)}
                className="inline-flex min-h-11 items-center gap-2 justify-self-start rounded-md px-2 text-sm font-medium outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring md:min-h-9"
            >
                <ChevronDown
                    className={cn(
                        'size-4 shrink-0 motion-safe:transition-transform',
                        open && 'rotate-180',
                    )}
                    aria-hidden="true"
                />
                Subcategorías ({count})
            </button>
            <div id={id} hidden={!open}>
                {children}
            </div>
        </div>
    );
}

function RowActions({
    category,
    onRename,
    onArchive,
    onDelete,
}: {
    category: CategoryChild;
    onRename: () => void;
    onArchive?: () => void;
    onDelete?: () => void;
}) {
    if (category.archived) {
        return (
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                onClick={() =>
                    router.post(
                        unarchive.url(category.id),
                        {},
                        { preserveScroll: true },
                    )
                }
            >
                <ArchiveRestore aria-hidden="true" />
                Desarchivar
                <span className="sr-only"> {category.name}</span>
            </Button>
        );
    }

    return (
        <div className="flex flex-wrap gap-2">
            <Button
                type="button"
                variant="outline"
                className="min-h-11"
                onClick={onRename}
            >
                <Pencil aria-hidden="true" />
                Renombrar
                <span className="sr-only"> {category.name}</span>
            </Button>
            {onArchive && (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    onClick={onArchive}
                >
                    <Archive aria-hidden="true" />
                    Archivar
                    <span className="sr-only"> {category.name}</span>
                </Button>
            )}
            {onDelete && (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    onClick={onDelete}
                >
                    <Trash2 aria-hidden="true" />
                    Borrar
                    <span className="sr-only"> {category.name}</span>
                </Button>
            )}
        </div>
    );
}

/**
 * Active categories of the current kind outside the tree being deleted
 * (the category itself and, for a parent, its children).
 */
function reassignTargets(
    activeRoots: CategoryRow[],
    deletingId: number,
): { id: number; label: string }[] {
    return activeRoots
        .filter((root) => root.id !== deletingId)
        .flatMap((root) => [
            { id: root.id, label: root.name },
            ...root.children
                .filter((child) => !child.archived && child.id !== deletingId)
                .map((child) => ({
                    id: child.id,
                    label: `${root.name} › ${child.name}`,
                })),
        ]);
}

export default function CategoriesIndex({ categories, kinds }: Props) {
    const [kind, setKind] = useState<CategoryKindValue>(kinds[0].value);
    const [creating, setCreating] = useState(false);
    const [renaming, setRenaming] = useState<CategoryChild | null>(null);
    const [archiving, setArchiving] = useState<ArchiveTarget | null>(null);
    const [deleting, setDeleting] = useState<CategoryChild | null>(null);
    const tabRefs = useRef<Record<string, HTMLButtonElement | null>>({});
    const pageErrors = formErrors(usePage().props.errors ?? {});

    const current = kinds.find((option) => option.value === kind) ?? kinds[0];
    const ofKind = categories.filter((category) => category.kind === kind);
    const activeRoots = ofKind.filter((category) => !category.archived);
    const archivedRoots = ofKind.filter((category) => category.archived);
    const archivedChildren = activeRoots.flatMap((root) =>
        root.children
            .filter((child) => child.archived)
            .map((child) => ({ child, parent: root })),
    );

    const onTabKeyDown = (
        event: KeyboardEvent<HTMLButtonElement>,
        index: number,
    ) => {
        const keys: Record<string, number> = {
            ArrowRight: (index + 1) % kinds.length,
            ArrowLeft: (index - 1 + kinds.length) % kinds.length,
            Home: 0,
            End: kinds.length - 1,
        };

        if (!(event.key in keys)) {
            return;
        }

        event.preventDefault();
        const next = kinds[keys[event.key]];
        setKind(next.value);
        tabRefs.current[next.value]?.focus();
    };

    return (
        <>
            <Head title="Categorías" />

            <div className="space-y-6">
                <FormError message={pageErrors.form} />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div
                        role="tablist"
                        aria-label="Tipo de categoría"
                        className="inline-flex rounded-xl border border-border bg-card p-1"
                    >
                        {kinds.map((option, index) => {
                            const selected = option.value === kind;

                            return (
                                <button
                                    key={option.value}
                                    ref={(element) => {
                                        tabRefs.current[option.value] = element;
                                    }}
                                    type="button"
                                    role="tab"
                                    id={`tab-${option.value}`}
                                    aria-selected={selected}
                                    aria-controls={`panel-${option.value}`}
                                    tabIndex={selected ? 0 : -1}
                                    onClick={() => setKind(option.value)}
                                    onKeyDown={(event) =>
                                        onTabKeyDown(event, index)
                                    }
                                    className={cn(
                                        'min-h-11 rounded-lg px-4 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring motion-safe:transition-colors',
                                        selected
                                            ? 'bg-accent text-accent-foreground'
                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                    )}
                                >
                                    {option.label}
                                </button>
                            );
                        })}
                    </div>

                    <Button
                        type="button"
                        className="min-h-11"
                        onClick={() => setCreating(true)}
                    >
                        <Plus aria-hidden="true" />
                        Nueva categoría
                    </Button>
                </div>

                <div
                    role="tabpanel"
                    id={`panel-${kind}`}
                    aria-labelledby={`tab-${kind}`}
                    className="space-y-6"
                >
                    {activeRoots.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No hay categorías activas de este tipo.
                        </p>
                    ) : (
                        <ul className="grid items-start gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {activeRoots.map((root) => {
                                const activeChildren = root.children.filter(
                                    (child) => !child.archived,
                                );

                                return (
                                    <li
                                        key={root.id}
                                        className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4"
                                    >
                                        <div className="flex flex-col gap-3">
                                            <h3 className="font-semibold">
                                                {root.name}
                                            </h3>
                                            <RowActions
                                                category={root}
                                                onRename={() =>
                                                    setRenaming(root)
                                                }
                                                onArchive={() =>
                                                    setArchiving({
                                                        category: root,
                                                        activeChildren:
                                                            activeChildren.length,
                                                    })
                                                }
                                                onDelete={() =>
                                                    setDeleting(root)
                                                }
                                            />
                                        </div>
                                        {activeChildren.length > 0 && (
                                            <SubcategoryToggle
                                                id={`subcategories-${root.id}`}
                                                count={activeChildren.length}
                                            >
                                                <ul
                                                    aria-label={`Subcategorías de ${root.name}`}
                                                    className="grid gap-3 border-l-2 border-border pl-4"
                                                >
                                                    {activeChildren.map(
                                                        (child) => (
                                                            <li
                                                                key={child.id}
                                                                className="flex flex-col gap-2"
                                                            >
                                                                <span>
                                                                    {child.name}
                                                                </span>
                                                                <RowActions
                                                                    category={
                                                                        child
                                                                    }
                                                                    onRename={() =>
                                                                        setRenaming(
                                                                            child,
                                                                        )
                                                                    }
                                                                    onArchive={() =>
                                                                        setArchiving(
                                                                            {
                                                                                category:
                                                                                    child,
                                                                                activeChildren: 0,
                                                                            },
                                                                        )
                                                                    }
                                                                    onDelete={() =>
                                                                        setDeleting(
                                                                            child,
                                                                        )
                                                                    }
                                                                />
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            </SubcategoryToggle>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}

                    <details className="rounded-xl border border-border bg-card">
                        <summary className="flex min-h-11 cursor-pointer items-center gap-2 rounded-xl px-4 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring">
                            <Archive className="size-5" aria-hidden="true" />
                            Archivadas (
                            {archivedRoots.length + archivedChildren.length})
                        </summary>
                        <div className="grid items-start gap-4 px-4 pb-4 sm:grid-cols-2 xl:grid-cols-3">
                            {archivedRoots.length + archivedChildren.length ===
                                0 && (
                                <p className="col-span-full text-sm text-muted-foreground">
                                    No hay categorías archivadas de este tipo.
                                </p>
                            )}
                            {archivedRoots.map((root) => (
                                <div key={root.id} className="space-y-2">
                                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                        <span className="font-medium">
                                            {root.name}
                                        </span>
                                        <RowActions
                                            category={root}
                                            onRename={() => setRenaming(root)}
                                        />
                                    </div>
                                    {root.children.map((child) => (
                                        <div
                                            key={child.id}
                                            className="ml-4 flex flex-col gap-2 border-l-2 border-border pl-4 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <span>{child.name}</span>
                                            {child.archived ? (
                                                <RowActions
                                                    category={child}
                                                    onRename={() =>
                                                        setRenaming(child)
                                                    }
                                                />
                                            ) : null}
                                        </div>
                                    ))}
                                </div>
                            ))}
                            {archivedChildren.map(({ child, parent }) => (
                                <div
                                    key={child.id}
                                    className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <span>
                                        <span className="text-muted-foreground">
                                            {parent.name} ›{' '}
                                        </span>
                                        {child.name}
                                    </span>
                                    <RowActions
                                        category={child}
                                        onRename={() => setRenaming(child)}
                                    />
                                </div>
                            ))}
                        </div>
                    </details>
                </div>
            </div>

            <CreateCategoryDialog
                key={kind}
                open={creating}
                onOpenChange={setCreating}
                kind={kind}
                kindLabel={current.singular}
                parentOptions={activeRoots.map((root) => ({
                    id: root.id,
                    name: root.name,
                }))}
            />

            {renaming && (
                <RenameCategoryDialog
                    key={renaming.id}
                    open
                    onOpenChange={(open) => !open && setRenaming(null)}
                    category={renaming}
                />
            )}

            {deleting && (
                <DeleteCategoryDialog
                    key={deleting.id}
                    open
                    onOpenChange={(open) => !open && setDeleting(null)}
                    category={deleting}
                    targets={reassignTargets(activeRoots, deleting.id)}
                />
            )}

            {archiving && (
                <ArchiveCategoryDialog
                    key={archiving.category.id}
                    open
                    onOpenChange={(open) => !open && setArchiving(null)}
                    category={archiving.category}
                    activeChildren={archiving.activeChildren}
                />
            )}
        </>
    );
}

CategoriesIndex.layout = {
    title: 'Categorías',
};
