import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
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
    describedBy,
    Field,
    FormError,
    formErrors,
    NativeSelect,
} from '@/components/finance/form-fields';
import { archive, store, update } from '@/routes/categories';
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
                            className="h-10"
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
                            type="button"
                            variant="outline"
                            onClick={() => close(false)}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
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
                            className="h-10"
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
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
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
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        Cancelar
                    </Button>
                    <Button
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
