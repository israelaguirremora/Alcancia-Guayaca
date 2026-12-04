import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    CheckboxField,
    describedBy,
    Field,
    FieldError,
    FormError,
    formErrors,
    NativeSelect,
} from '@/components/finance/form-fields';
import { archive, deletion, destroy, store, update } from '@/routes/categories';
import type { CategoryChild, CategoryKindValue } from '@/types/finance';

type DialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

export function CreateCategoryDialog({
    open,
    onOpenChange,
    kind,
    kindLabel,
    parentOptions,
}: DialogProps & {
    kind: CategoryKindValue;
    kindLabel: string;
    parentOptions: { id: number; name: string }[];
}) {
    const form = useForm({ name: '', parent_id: '' });
    const errors = formErrors(form.errors);

    const close = (value: boolean) => {
        if (!value) {
            form.reset();
            form.clearErrors();
        }
        onOpenChange(value);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            name: data.name,
            kind,
            parent_id: data.parent_id === '' ? null : Number(data.parent_id),
        }));
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => close(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={close}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Nueva categoría</DialogTitle>
                    <DialogDescription>
                        Tipo: <strong>{kindLabel}</strong>.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <FormError message={errors.form} />

                    <Field
                        id="category-name"
                        label="Nombre"
                        error={errors.name}
                    >
                        <Input
                            id="category-name"
                            className="h-10 max-sm:min-h-11"
                            autoComplete="off"
                            maxLength={100}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            {...describedBy('category-name', errors.name)}
                        />
                    </Field>

                    <Field
                        id="category-parent"
                        label="Categoría padre (opcional)"
                        error={errors.parent_id ?? errors.kind}
                        hint="Elige una categoría para crear una subcategoría."
                    >
                        <NativeSelect
                            id="category-parent"
                            value={form.data.parent_id}
                            onChange={(event) =>
                                form.setData('parent_id', event.target.value)
                            }
                            {...describedBy(
                                'category-parent',
                                errors.parent_id,
                                true,
                            )}
                        >
                            <option value="">
                                Ninguna (categoría principal)
                            </option>
                            {parentOptions.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>

                    <DialogFooter>
                        <Button
                            className="max-sm:min-h-11"
                            type="button"
                            variant="outline"
                            onClick={() => close(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            className="max-sm:min-h-11"
                            type="submit"
                            disabled={form.processing}
                        >
                            Crear categoría
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function RenameCategoryDialog({
    open,
    onOpenChange,
    category,
}: DialogProps & { category: CategoryChild }) {
    const form = useForm({ name: category.name });
    const errors = formErrors(form.errors);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(update.url(category.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Renombrar categoría</DialogTitle>
                    <DialogDescription>
                        El tipo y la categoría padre no se pueden cambiar.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <FormError message={errors.form} />

                    <Field
                        id="category-rename"
                        label="Nombre"
                        error={errors.name}
                    >
                        <Input
                            id="category-rename"
                            className="h-10 max-sm:min-h-11"
                            autoComplete="off"
                            maxLength={100}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            {...describedBy('category-rename', errors.name)}
                        />
                    </Field>

                    <DialogFooter>
                        <Button
                            className="max-sm:min-h-11"
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            className="max-sm:min-h-11"
                            type="submit"
                            disabled={form.processing}
                        >
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function ArchiveCategoryDialog({
    open,
    onOpenChange,
    category,
    activeChildren,
}: DialogProps & { category: CategoryChild; activeChildren: number }) {
    const form = useForm({});
    const errors = formErrors(form.errors);

    const confirm = () => {
        form.post(archive.url(category.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>¿Archivar «{category.name}»?</DialogTitle>
                    <DialogDescription>
                        La categoría dejará de aparecer al registrar nuevos
                        movimientos. Su historial se conserva y puedes
                        desarchivarla cuando quieras.
                    </DialogDescription>
                </DialogHeader>

                <FormError message={errors.form} />

                {activeChildren > 0 && (
                    <div className="rounded-lg border border-warning-line bg-warning-subtle px-3 py-2 text-sm text-warning-fg">
                        <strong>Atención:</strong> también se archivarán sus{' '}
                        {activeChildren}{' '}
                        {activeChildren === 1
                            ? 'subcategoría'
                            : 'subcategorías'}
                        .
                    </div>
                )}

                <DialogFooter>
                    <Button
                        className="max-sm:min-h-11"
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Cancelar
                    </Button>
                    <Button
                        className="max-sm:min-h-11"
                        type="button"
                        variant="destructive"
                        disabled={form.processing}
                        onClick={confirm}
                    >
                        Archivar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

type DeletionSummary = {
    children: number;
    active_movements: number;
    templates: number;
    active_templates: number;
    archived_templates: number;
};

const RESOLUTIONS = [
    {
        value: 'archive',
        label: 'Archivarla',
        hint: 'No se borra: deja de ofrecerse al registrar movimientos (también sus subcategorías) y los movimientos la conservan.',
    },
    {
        value: 'reassign',
        label: 'Reasignar los movimientos y borrarla',
        hint: 'Los movimientos pasan a otra categoría del mismo tipo.',
    },
    {
        value: 'uncategorize',
        label: 'Borrarla y dejar los movimientos sin categoría',
        hint: 'Los movimientos se conservan, pero sin categoría.',
    },
] as const;

/**
 * Delete a category for real. The dialog first asks the server (read-only)
 * how many subcategories and active movements the tree has; with active
 * movements the user picks one of three ways out.
 */
export function DeleteCategoryDialog({
    open,
    onOpenChange,
    category,
    targets,
}: DialogProps & {
    category: CategoryChild;
    /** Active categories of the same kind outside the deleted tree. */
    targets: { id: number; label: string }[];
}) {
    const [summary, setSummary] = useState<DeletionSummary | null>(null);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [confirmed, setConfirmed] = useState(false);
    const form = useForm({ resolution: '', target_id: '' });
    const errors = formErrors(form.errors);

    useEffect(() => {
        let cancelled = false;

        fetch(deletion.url(category.id), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        })
            .then((response) =>
                response.ok ? response.json() : Promise.reject(),
            )
            .then((data: DeletionSummary) => !cancelled && setSummary(data))
            .catch(
                () =>
                    !cancelled &&
                    setLoadError(
                        'No se pudo consultar la categoría. Cierra el diálogo e inténtalo de nuevo.',
                    ),
            );

        return () => {
            cancelled = true;
        };
    }, [category.id]);

    const movements = summary?.active_movements ?? 0;
    const hasMovements = movements > 0;
    const resolution = form.data.resolution;
    const movementsText = `${movements} ${movements === 1 ? 'movimiento activo' : 'movimientos activos'}`;
    const templates = summary?.templates ?? 0;
    const templatesText = `${templates} ${templates === 1 ? 'pago programado' : 'pagos programados'} (${summary?.active_templates ?? 0} ${summary?.active_templates === 1 ? 'activo' : 'activos'}, ${summary?.archived_templates ?? 0} ${summary?.archived_templates === 1 ? 'archivado' : 'archivados'})`;
    // What happens to the templates with the chosen way out.
    const templatesEffect = !hasMovements
        ? 'Al borrarla, quedarán sin categoría.'
        : resolution === 'archive'
          ? 'Al archivarla, no cambian.'
          : resolution === 'reassign'
            ? 'Pasarán a la categoría elegida, como los movimientos.'
            : resolution === 'uncategorize'
              ? 'Quedarán sin categoría, como los movimientos.'
              : 'Elige qué hacer con los movimientos para ver qué pasa con ellos.';
    const blocked =
        summary === null ||
        form.processing ||
        (hasMovements && resolution === 'uncategorize' && !confirmed);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            resolution: hasMovements ? data.resolution || null : null,
            target_id:
                hasMovements && data.resolution === 'reassign'
                    ? data.target_id || null
                    : null,
        }));
        form.delete(destroy.url(category.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>¿Borrar «{category.name}»?</DialogTitle>
                    <DialogDescription>
                        Borrar es definitivo: la categoría desaparece y no se
                        puede recuperar. Los movimientos dados de baja que la
                        usaban quedan sin categoría.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4" noValidate>
                    <FormError
                        message={errors.form ?? loadError ?? undefined}
                    />

                    <p aria-live="polite" className="sr-only">
                        {summary === null && !loadError
                            ? 'Consultando la categoría…'
                            : ''}
                    </p>
                    {summary === null && !loadError && (
                        <p className="text-sm text-muted-foreground">
                            Consultando la categoría…
                        </p>
                    )}

                    {summary !== null && summary.children > 0 && (
                        <div className="rounded-lg border border-warning-line bg-warning-subtle px-3 py-2 text-sm text-warning-fg">
                            Borrar esta categoría también borra sus
                            subcategorías ({summary.children}).
                        </div>
                    )}

                    {summary !== null && templates > 0 && (
                        <div
                            aria-live="polite"
                            className="rounded-lg border border-warning-line bg-warning-subtle px-3 py-2 text-sm text-warning-fg"
                        >
                            La usan {templatesText}. {templatesEffect}
                        </div>
                    )}

                    {summary !== null && !hasMovements && (
                        <p className="text-sm">
                            No tiene movimientos activos, así que se borrará
                            directamente.
                        </p>
                    )}

                    {hasMovements && (
                        <fieldset
                            className="grid gap-2"
                            aria-describedby={
                                errors.resolution
                                    ? 'category-resolution-error'
                                    : undefined
                            }
                        >
                            <legend className="mb-2 text-sm font-medium">
                                La categoría tiene {movementsText}. ¿Qué hacemos
                                con ellos?
                            </legend>
                            {RESOLUTIONS.map((option) => {
                                const id = `category-resolution-${option.value}`;

                                return (
                                    <div
                                        key={option.value}
                                        className="flex items-start gap-3 rounded-md border border-input bg-card px-3 py-2 has-checked:border-ring has-checked:bg-accent"
                                    >
                                        <input
                                            id={id}
                                            type="radio"
                                            name="category-resolution"
                                            value={option.value}
                                            checked={
                                                resolution === option.value
                                            }
                                            onChange={() =>
                                                form.setData(
                                                    'resolution',
                                                    option.value,
                                                )
                                            }
                                            aria-describedby={`${id}-hint`}
                                            className="mt-1 size-4 shrink-0 accent-primary"
                                        />
                                        <label
                                            htmlFor={id}
                                            className="grid min-h-11 flex-1 cursor-pointer content-center gap-0.5 text-sm"
                                        >
                                            <span className="font-medium">
                                                {option.label}
                                            </span>
                                            <span
                                                id={`${id}-hint`}
                                                className="text-muted-foreground"
                                            >
                                                {option.hint}
                                            </span>
                                        </label>
                                    </div>
                                );
                            })}
                            <FieldError
                                id="category-resolution-error"
                                message={errors.resolution}
                            />
                        </fieldset>
                    )}

                    {hasMovements && resolution === 'reassign' && (
                        <Field
                            id="category-target"
                            label="Mover los movimientos a"
                            error={errors.target_id}
                        >
                            <NativeSelect
                                id="category-target"
                                className="h-11 md:h-10"
                                value={form.data.target_id}
                                onChange={(event) =>
                                    form.setData(
                                        'target_id',
                                        event.target.value,
                                    )
                                }
                                {...describedBy(
                                    'category-target',
                                    errors.target_id,
                                )}
                            >
                                <option value="">Elige una categoría</option>
                                {targets.map((target) => (
                                    <option key={target.id} value={target.id}>
                                        {target.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}

                    {hasMovements && resolution === 'uncategorize' && (
                        <CheckboxField
                            id="category-confirm-uncategorize"
                            label={`Entiendo que ${movementsText} quedarán sin categoría.`}
                            checked={confirmed}
                            onChange={setConfirmed}
                        />
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            className="min-h-11"
                            disabled={blocked}
                        >
                            {hasMovements && resolution === 'archive'
                                ? 'Archivar'
                                : 'Borrar'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
