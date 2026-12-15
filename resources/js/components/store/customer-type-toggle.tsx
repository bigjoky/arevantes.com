import { router } from '@inertiajs/react';
import type { CustomerType, StoreShared } from '@/types/store';

const options: { value: CustomerType; label: string }[] = [
    { value: 'retail', label: 'Particular' },
    { value: 'business', label: 'Empresa' },
];

export function CustomerTypeToggle({ store }: { store: StoreShared }) {
    const choose = (value: CustomerType) => {
        if (value !== store.customer_type) {
            router.post(
                `${store.base}/tipo-cliente`,
                { customer_type: value },
                { preserveScroll: true, preserveState: true },
            );
        }
    };

    return (
        <div
            role="group"
            aria-label="Tipo de cliente"
            className="flex rounded-[10px] bg-[#eef3f1] p-1"
        >
            {options.map((option) => {
                const active = option.value === store.customer_type;

                return (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={active}
                        onClick={() => choose(option.value)}
                        className={
                            active
                                ? 'h-9 rounded-lg bg-white px-4 text-[15px] font-semibold text-[#003c32] shadow-sm'
                                : 'h-9 rounded-lg px-4 text-[15px] font-medium text-[#3f4f4a] hover:text-[#003c32]'
                        }
                    >
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}
