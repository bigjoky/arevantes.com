export type CustomerType = 'retail' | 'business';

export type StoreShared = {
    name: string;
    base: string;
    customer_type: CustomerType;
    cart_count: number;
    buyer: { name: string; business_pending: boolean } | null;
    delivery: { zones: string[]; pickups: string[] };
    legal: { terms: boolean; withdrawal: boolean };
    /** Web principal, solo si la tienda va en su propio subdominio. */
    site_url: string;
};

export type StoreFormat = {
    variant_id: number;
    label: string;
    units: number;
    sku: string | null;
    price_excl: number | null;
    price_incl: number | null;
    price: number | null;
    stock: number;
};

export type StoreProduct = {
    id: number;
    variant_id: number;
    name: string;
    brand?: string | null;
    brand_logo?: string | null;
    format?: string | null;
    formats?: StoreFormat[];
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
    dimensions?: {
        length_cm: number;
        width_cm: number;
        height_cm: number;
    } | null;
    weight_kg?: number | null;
};

export type StoreCartLine = {
    id: number;
    product_id: number | null;
    name: string;
    format?: string | null;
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
