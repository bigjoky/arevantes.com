export type CustomerType = 'retail' | 'business';

export type StoreShared = {
    name: string;
    base: string;
    customer_type: CustomerType;
    cart_count: number;
    buyer: { name: string; business_pending: boolean } | null;
    delivery: { zones: string[]; pickups: string[] };
};

export type StoreProduct = {
    id: number;
    variant_id: number;
    name: string;
    sku: string;
    image: string | null;
    tax_rate: number;
    price_excl: number | null;
    price_incl: number | null;
    price: number | null;
    stock: number;
    description?: string;
    unit?: string | null;
    images?: string[];
};

export type StoreCartLine = {
    id: number;
    product_id: number | null;
    name: string;
    sku: string | null;
    image: string | null;
    quantity: number;
    stock: number;
    available: boolean;
    unit_price: number;
    line_total: number;
};

export type StoreCart = {
    lines: StoreCartLine[];
    count: number;
    sub_total: number;
    discount_total?: number;
    tax_total: number;
    shipping_total: number | null;
    total: number;
    shipping_option: string | null;
};

export type DeliveryChoice = {
    identifier: string;
    kind: 'ship' | 'pickup';
    zone: string | null;
    name: string;
    description: string | null;
    price: number | null;
    available: boolean;
};
