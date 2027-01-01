export type NavLink = {
    type: "link";
    label: string;
    route: string;
    url: string;
    app: boolean;
    active: string[];
    icon: string;
};

export type NavGroup = {
    type: "group";
    key: string;
    label: string;
    icon: string;
    active: string[];
    items: Omit<NavLink, "type">[];
};

export type NavEntry = NavLink | NavGroup;

export type Me = {
    user: {
        id: number;
        name: string;
        username: string;
        email: string;
        initials: string;
        roles: string[];
        is_super_admin: boolean;
    };
    permissions: string[];
    csrf_token: string;
    app: { name: string; tagline: string; url: string };
    navigation: NavEntry[];
    settings_menu: {
        heading: string;
        items: {
            label: string;
            description: string;
            route: string;
            url: string;
            icon: string;
        }[];
    }[];
    warehouses: Warehouse[];
    links: {
        profile: string;
        settings: string;
        notifications: string;
        logout: string;
    };
};

export type Warehouse = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
};

export type Tone = "sky" | "emerald" | "violet" | "rose" | "slate";

export type Dashboard = {
    date: string;
    user_name: string;
    warehouse_id: number | null;
    warehouses: Warehouse[];
    cards: {
        key: string;
        label: string;
        value: number;
        hint: string;
        icon: string;
        tone: Tone;
        url: string | null;
    }[];
    orders: {
        url: string;
        statuses: {
            status: string;
            label: string;
            hint: string | null;
            total: number;
            url: string;
        }[];
    } | null;
    resi: {
        from: string;
        to: string;
        total: number;
        max_days: number;
        days: { date: string; dow: string; label: string; today: boolean }[];
        day_totals: number[];
        rows: {
            courier_id: number | null;
            name: string;
            code: string | null;
            total: number;
            total_url: string;
            days: { count: number; url: string | null }[];
        }[];
    } | null;
    chart: {
        in: number;
        out: number;
        max: number;
        days: {
            date: string;
            label: string;
            today: boolean;
            in: number;
            out: number;
        }[];
        url: string;
        url_label: string;
    } | null;
    low_stock: {
        count: number;
        url: string | null;
        rows: {
            sku: string;
            product_name: string;
            variant_name: string | null;
            warehouse_code: string;
            available: number;
            min_stock: number;
            unit_code: string | null;
            url: string;
        }[];
    } | null;
    receipts: {
        url: string;
        today: {
            id: number;
            number: string;
            supplier: string | null;
            warehouse_code: string | null;
            items_count: number;
            status: string;
            status_label: string;
            url: string;
        }[];
    } | null;
    activities:
        | {
              id: number;
              event: string;
              event_label: string;
              description: string;
              user_name: string | null;
              module_label: string;
              created_at: string;
              created_human: string;
          }[]
        | null;
    activities_url: string | null;
};

/* ---------- Daftar Pesanan (/api/sales/orders) ---------- */

export type Query = Record<string, string>;

export type OrderLine = {
    sku: string;
    name: string;
    qty: number | null;
    tag: "paket" | "unmapped" | null;
};

export type OrderRow = {
    id: number;
    number: string;
    external_number: string | null;
    status: string;
    status_label: string;
    platform: "shopee" | "tiktok" | null;
    is_marketplace: boolean;
    channel: string;
    warehouse: { code: string; name: string };
    outbound_purpose: string | null;
    created_at: string;
    completed_at: string | null;
    qc: { unchecked: boolean; checked: boolean; note: string | null };
    sync_error: { message: string; unmapped: boolean; url: string } | null;
    sync_issue: string | null;
    lines: OrderLine[];
    shipment: {
        kind: string;
        label: string;
        tone: "slate" | "sky" | "amber";
        title: string | null;
        when: string | null;
    } | null;
    courier: {
        name: string | null;
        service: string | null;
        speed: string | null;
        tracking_number: string | null;
    } | null;
    label_print: { printed: boolean; label: string; title: string } | null;
    deadline: { at: string; state: "past" | "soon" | "later" } | null;
    marketplace: {
        platform: "shopee" | "tiktok";
        platform_name: string;
        label: string | null;
        color: string;
        hint: string;
        raw: string | null;
        synced_at: string | null;
        synced_ago: string | null;
        note: {
            tone: "rose" | "emerald" | "amber";
            text: string;
            title: string | null;
        } | null;
        auto_shipped: boolean;
        qc: "unchecked" | "checked" | null;
    } | null;
    bulk: {
        arrange: boolean;
        arranged: boolean;
        manual: boolean;
        label: boolean;
        reprint: boolean;
        pick: boolean;
        picklist: boolean;
        invoice: boolean;
        qc: boolean;
    };
    actions: {
        show: string;
        edit: string | null;
        shipment: { url: string; label: string } | null;
        pick_list: string | null;
        resync: { url: string; confirm: string } | null;
        history: string;
    };
};

export type Option = { value: string; label: string };

export type OrderList = {
    query: Query;
    default_dates: boolean;
    /** Saklar Semua / Instan / Ekspedisi di atas tab status (param `speed`: '' | fast | regular). */
    speed_groups: { key: string; label: string; hint: string; total: number }[];
    /** Saklar Semua / Marketplace / Manual (param `platform`: '' | marketplace | manual). */
    source_groups: { key: string; label: string; hint: string; total: number }[];
    tabs: {
        key: string;
        label: string;
        hint: string;
        next: string | null;
        total: number;
    }[];
    marketplace: {
        total: number;
        statuses: {
            key: string;
            label: string;
            hint: string;
            total: number;
            urgent: boolean;
        }[];
        out_of_sync: number;
        legacy_shopee: string | null;
    };
    qc: {
        filter: "skipped" | "unchecked" | "checked" | null;
        count: number;
        banner: boolean;
    };
    cancel_requests: {
        total: number;
        packed: number;
        items: {
            id: number;
            number: string;
            status: string;
            status_label: string;
            platform: "shopee" | "tiktok" | null;
            warehouse: string | null;
            url: string;
        }[];
        show_all: boolean;
    };
    chips: {
        kinds: Option[];
        purposes: Option[] | null;
        platforms: Option[];
        shops: { name: string; platform: "shopee" | "tiktok" | null }[];
        couriers: { value: string; name: string; count: number }[];
        expeditions: {
            value: string;
            label: string;
            hint: string;
            count: number;
        }[];
    };
    saved_filters: {
        id: number;
        name: string;
        query: Query;
        active: boolean;
        delete_url: string;
    }[];
    current_query: Query;
    options: {
        warehouses: { id: number; code: string; name: string }[];
        shipping_methods: { value: string; label: string; icon: string }[];
        search_fields: Option[];
        date_fields: Option[];
        sorts: Option[];
        per_page: number[];
        quick_dates: { label: string; from: string; to: string }[];
    };
    search_terms: number;
    buyer_notes: { count: number; url: string } | null;
    orders: OrderRow[];
    pagination: {
        total: number;
        per_page: number;
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
    };
    can: {
        create: boolean;
        fulfill: boolean;
        confirm: boolean;
        skip_scan: boolean;
    };
    urls: {
        blade: string;
        export: string;
        create: string;
        bulk_pick: string;
        bulk_shipment: string;
        bulk_qc_check: string;
        labels: string;
        pick_list_bulk: string;
        invoice: string;
        pending_tracking: string;
        saved_filter_store: string;
    };
};

export type ActionResult = {
    type: "success" | "info" | "error";
    message: string;
    failures: Record<string, string>;
};

export type OrderHistory = {
    order: {
        number: string;
        channel: string;
        external_number: string | null;
        url: string;
        synced_at: string | null;
    };
    logs: {
        id: number;
        event: string;
        event_label: string;
        description: string;
        user: string;
        at: string;
        at_full: string;
        changes: { field: string; old: unknown; new: unknown }[];
    }[];
};

export type BuyerNotes = {
    total: number;
    orders: {
        id: number;
        number: string;
        external_number: string | null;
        tracking_number: string | null;
        platform: "shopee" | "tiktok" | null;
        channel: string;
        courier: string | null;
        note: string | null;
        url: string;
    }[];
};

/** Hasil aksi satu pesanan: sama dengan aksi massal, ditambah tujuan bila halaman harus berpindah. */
export type OrderActionResult = ActionResult & { redirect?: string | null };

export type OrderDetailItem = {
    key: string;
    number: number | null;
    kind: "item" | "bundle" | "component";
    sku: string;
    product: string;
    variant: string | null;
    qty: number;
    unit: string;
    per_bundle: number | null;
    available: number | null;
    short: boolean;
    picks: { location: string | null; qty: number }[];
    price: number | null;
    subtotal: number | null;
    notes: string | null;
};

export type OrderDetail = {
    order: {
        id: number;
        number: string;
        external_number: string | null;
        status: string;
        status_label: string;
        status_hint: string | null;
        platform: "shopee" | "tiktok" | null;
        is_marketplace: boolean;
        is_outbound: boolean;
        is_self_pickup: boolean;
        customer_name: string;
        channel: string | null;
        description: string;
        list_url: string;
        blade_url: string;
    };
    actions: {
        resync: { url: string; confirm: string } | null;
        cancel: string | null;
        delete: string | null;
        edit: string | null;
        confirm: string | null;
        reopen: string | null;
        pick_list: string | null;
        invoice: string | null;
        shipping_label: string | null;
        shipment: { url: string; label: string; primary: boolean } | null;
        next:
            | {
                  kind: "picking" | "qc" | "handover";
                  label: string;
                  url: string;
              }
            | {
                  kind: "hand_to_customer";
                  label: string;
                  url: string;
                  confirm: string;
              }
            | null;
        return_create: string | null;
    };
    banners: {
        qc_skip: {
            checked: boolean;
            platform: string;
            shipped_at: string | null;
            checker: string | null;
            checked_at: string | null;
            note: string | null;
            check_url: string | null;
            adjustment_url: string | null;
        } | null;
        qc_hold: {
            reason: string;
            by: string;
            at: string | null;
            qc_url: string | null;
        } | null;
        substitutions: {
            qty: number;
            from: string | null;
            to: string | null;
            reason: string;
            user: string;
            at: string;
        }[];
        manual_counts: {
            qty: number;
            sku: string | null;
            reason: string;
            user: string;
            source: string;
            at: string;
        }[];
        cancel_request: {
            platform: string;
            requested: boolean;
            hold: string;
            restock: string | null;
        } | null;
        marketplace: {
            platform: "shopee" | "tiktok";
            platform_label: string;
            external_number: string | null;
            status_label: string;
            parts: string[];
            sync_error: string | null;
            unmapped: { mapping_url: string | null; has_card: boolean } | null;
            arrange_hint: boolean;
        } | null;
        shortage: {
            warehouse: string;
            items: string[];
            transfers_url: string | null;
        } | null;
        cancelled: { at: string | null; reason: string | null } | null;
        packed: { handover_url: string } | null;
    };
    sku_mapping: {
        platform: "shopee" | "tiktok";
        platform_label: string;
        can_map: boolean;
        map_url: string;
        lookup_url: string;
        rows: {
            mapping_id: number;
            sku: string;
            name: string;
            variation: string | null;
            qty: number;
            suggestions: { target: string; label: string }[];
            create_product_url: string | null;
        }[];
    } | null;
    steps:
        | { key: string; label: string; state: "done" | "current" | "todo" }[]
        | null;
    shipment: {
        method: "pickup" | "dropoff" | null;
        method_label: string;
        arranged: string | null;
        detail: {
            label: string;
            value: string;
            note: string | null;
            mono: boolean;
        };
        deadline: { label: string; past: boolean } | null;
        label_print: string;
        qc_checker: string | null;
        packing_photo_url: string | null;
        handover: { number: string; url: string | null } | null;
    } | null;
    info: {
        order_date: string;
        channel: string | null;
        external_number: string | null;
        warehouse: { code: string; name: string };
        outbound_purpose: string | null;
        customer_name: string;
        customer_phone: string | null;
        shipping_address: string | null;
        payment: {
            method: string | null;
            status: string | null;
            status_label: string | null;
        } | null;
        delivery: {
            self_pickup: boolean;
            courier: string | null;
            service: string | null;
            tracking_number: string | null;
            tracking_url: string | null;
        };
        creator: string | null;
        created_at: string;
        timeline: { label: string; at: string }[];
        movement: { number: string; url: string | null } | null;
        notes: string | null;
    };
    items: {
        show_availability: boolean;
        show_picks: boolean;
        rows: OrderDetailItem[];
        total_qty: number;
        subtotal: number;
        discount: number;
        shipping_fee: number;
        grand_total: number;
    };
    ship_form: {
        url: string;
        couriers: { id: number; name: string }[];
        courier_id: number | null;
        courier_service: string | null;
        tracking_number: string | null;
    } | null;
    shopee_income: {
        final: boolean;
        sections: {
            title: string;
            rows: { label: string; amount: number }[];
        }[];
        escrow: number;
        fees: number;
        synced_at: string | null;
        items: {
            name: string;
            sku: string;
            model: string | null;
            voucher: number;
            qty: number;
            original_price: number;
            discounted_price: number;
        }[];
        funded: { label: string; amount: number }[];
    } | null;
    tiktok_payment: {
        currency: string;
        rows: { label: string; amount: number; total: boolean }[];
    } | null;
    hint: string;
    returns: {
        id: number;
        number: string;
        date: string;
        good: number;
        damaged: number;
        missing: number;
        status: "draft" | "received";
        status_label: string;
        status_hint: string;
        url: string | null;
    }[];
    history: { more_url: string | null; logs: OrderHistory["logs"] };
};

export type PageInfo = {
    total: number;
    per_page: number;
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
};

export type QcQueueRow = {
    id: number;
    number: string;
    external_number: string | null;
    customer_name: string;
    warehouse: string | null;
    courier: string | null;
    tracking_number: string | null;
    shipment: string | null;
    picking_at: string | null;
    picking_since: string | null;
    age: "late" | "warn" | "ok" | null;
    qty: number;
    hold: { reason: string; by: string | null; at: string | null } | null;
    url: string;
};

export type QcQueue = {
    query: Query;
    warehouse_id: number;
    filtered: boolean;
    held: boolean;
    held_count: number;
    waiting_hours: number;
    options: {
        warehouses: { id: number; code: string; name: string }[];
        couriers: { id: number; name: string }[];
        shipping_methods: Option[];
    };
    rows: QcQueueRow[];
    pagination: PageInfo;
    can: { qc_settings: boolean };
    urls: { lookup: string; blade: string };
};

export type QcLine = {
    variant_id: number;
    sku: string;
    barcode: string | null;
    aliases: string[];
    name: string;
    qty: number;
    exempt: boolean;
    exempt_reason: string | null;
};

export type QcScan = {
    order: {
        id: number;
        number: string;
        status: string;
        status_label: string;
        warehouse_id: number;
        description: string;
        detail_url: string | null;
        queue_url: string;
    };
    not_picking: string | null;
    hold: { reason: string; by: string; at: string | null } | null;
    lines: QcLine[];
    bundles: Record<string, Record<string, number>>;
    substitutions: {
        qty: number;
        from: string | null;
        to: string | null;
        reason: string;
        user: string | null;
        at: string;
    }[];
    can: { substitute: boolean };
    urls: {
        complete: string;
        hold: string;
        release: string;
        substitute: string | null;
        scan_miss: string;
    };
};

export type QcLogOrder = {
    number: string;
    tracking_number: string | null;
    warehouse: string | null;
    url: string | null;
} | null;

export type QcLogPage = {
    query: Query;
    from: string;
    to: string;
    warehouses: { id: number; code: string; name: string }[];
    export_url: string;
    pagination: PageInfo;
};

export type QcSubstitutionLog = QcLogPage & {
    rows: {
        id: number;
        at: string;
        order: QcLogOrder;
        from: { sku: string | null; name: string | null };
        to: { sku: string | null; name: string | null };
        qty: number;
        reason: string;
        user: string | null;
    }[];
};

export type QcManualLog = QcLogPage & {
    by_user: {
        user_id: number;
        name: string | null;
        rows: number;
        qty: number;
    }[];
    rows: {
        id: number;
        at: string;
        order: QcLogOrder;
        variant: { sku: string | null; name: string | null };
        qty: number;
        reason: string | null;
        source: string;
        user: string | null;
    }[];
};

export type QcDuplicateLog = QcLogPage & {
    contexts: Option[];
    rows: {
        id: number;
        at: string;
        code: string;
        context: string;
        order: QcLogOrder;
        order_status: string;
        warehouse: string | null;
        user: string | null;
    }[];
};

export type QcExemptList = {
    query: Query;
    can: { qc_settings: boolean };
    urls: { store: string; variants: string };
    rows: {
        id: number;
        sku: string | null;
        name: string | null;
        reason: string | null;
        created_at: string | null;
        creator: string | null;
        delete_url: string;
    }[];
    pagination: PageInfo;
};

export type ActivityHistoryData = {
    more_url: string | null;
    logs: OrderHistory["logs"];
};

export type CreateMenuItem = {
    label: string;
    hint: string | null;
    url: string;
    icon: string;
};

export type MovementType = {
    key: string;
    label: string;
    color: string;
    hint: string | null;
};

export type StockStatus = {
    key: "short" | "out" | "low" | "ok";
    label: string;
    color: "rose" | "slate" | "amber" | "emerald";
    hint: string;
};

export type StockCartonInfo = {
    count: number;
    pcs: number;
    loose: number;
    text: string;
    url: string | null;
};

export type StockVariantRow = {
    id: number;
    sku: string;
    product: string | null;
    name: string | null;
    unit: string | null;
    on_hand: number;
    location_count: number;
    reserved: number;
    reserved_waiting: number;
    reserved_picked: number;
    available: number;
    /** Koli nyata (tabel Koli) atau perkiraan dari Isi per Koli (count 0, text diawali ≈). */
    carton: StockCartonInfo | null;
    held: number;
    sellable: number | null;
    minimum: number | null;
    status: StockStatus;
    orders_url: string | null;
    drafts_url: string | null;
    location_url: string;
    card_url: string;
};

export type StockLocationRow = {
    id: number;
    sku: string;
    product: string;
    name: string | null;
    unit: string | null;
    warehouse: string;
    location: string | null;
    qty: number;
    carton: StockCartonInfo | null;
    picked: number;
    free: number;
    card_url: string;
};

export type StockBundleRow = {
    id: number;
    sku: string;
    name: string;
    is_active: boolean;
    items: {
        sku: string | null;
        qty: number;
        available: number;
        unit: string | null;
        limiting: boolean;
        stock_url: string;
    }[];
    reserved: number;
    available: number;
    sellable: number | null;
    orders_url: string | null;
    edit_url: string | null;
};

type StockBase = {
    query: Query;
    filter: string | null;
    filtered: boolean;
    search_terms: number;
    show_sellable: boolean;
    options: {
        warehouses: { id: number; code: string; name: string }[];
        filters: Option[];
        per_page: number[];
    };
    urls: { export: string; blade: string };
    create_menu: CreateMenuItem[];
    pagination: PageInfo;
};

export type StockList =
    | (StockBase & { mode: "variant"; rows: StockVariantRow[] })
    | (StockBase & {
          mode: "location";
          total_qty: number;
          rows: StockLocationRow[];
      })
    | (StockBase & { mode: "bundle"; rows: StockBundleRow[] });

export type StockCard = {
    query: Query;
    from: string;
    to: string;
    from_label: string;
    to_label: string;
    missing_code: string | null;
    options: {
        warehouses: { id: number; code: string; name: string }[];
        locations: { id: number; code: string }[];
    };
    variant: {
        id: number;
        sku: string;
        barcode: string | null;
        product: string;
        name: string | null;
        label: string;
        unit: string | null;
    } | null;
    summary: {
        opening: number;
        in: number;
        out: number;
        closing: number;
        carried: number;
        first_page: boolean;
    } | null;
    rows: {
        id: number;
        date: string;
        number: string;
        movement_url: string;
        type: string;
        type_label: string;
        type_color: string;
        type_hint: string | null;
        location: string;
        reference: string | null;
        in: number;
        out: number;
        balance: number;
    }[];
    pagination: PageInfo | null;
    urls: { variants: string };
    create_menu: CreateMenuItem[];
};

export type MovementList = {
    query: Query;
    filtered: boolean;
    options: {
        warehouses: { id: number; code: string; name: string }[];
        types: Option[];
    };
    rows: {
        id: number;
        number: string;
        date: string;
        type: MovementType;
        warehouse: string | null;
        reference: string | null;
        items_count: number;
        creator: string | null;
        url: string;
    }[];
    pagination: PageInfo;
    urls: { export: string };
    create_menu: CreateMenuItem[];
};

export type MovementDetail = {
    movement: {
        id: number;
        number: string;
        type: MovementType;
        date: string;
        warehouse: string;
        reference: string | null;
        creator: string | null;
        created_at: string;
        notes: string | null;
        signed: boolean;
        show_from: boolean;
        show_to: boolean;
        to_label: string;
        list_url: string;
    };
    items: {
        no: number;
        sku: string;
        product: string;
        name: string | null;
        unit: string | null;
        from: string;
        to: string;
        qty: number;
        notes: string | null;
    }[];
    history: ActivityHistoryData;
};

/* ---------- Master Data (fase 3b) ---------- */

export type MasterResult = {
    type: "success" | "info" | "warning" | "error";
    message: string;
    redirect: string | null;
};

/** Hasil scan serah terima: speech = nama ekspedisi yang diucapkan browser ("Shopee Instan"), null bila gagal. */
export type HandoverScanResult = MasterResult & { speech: string | null };

export type MasterCan = { create: boolean; edit: boolean; delete: boolean };

export type WarehouseOption = {
    id: number;
    code: string;
    name: string;
    is_active?: boolean;
};

export type Pagination = {
    total: number;
    per_page: number;
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
};

type MasterList<Row, Extra = object> = {
    query: Query;
    filtered: boolean;
    rows: Row[];
    pagination: Pagination;
    can: MasterCan;
} & Extra;

export type UnitRow = {
    id: number;
    code: string;
    name: string;
    products_count: number;
    is_active: boolean;
    edit_url: string;
};
export type UnitList = MasterList<
    UnitRow,
    { options: { statuses: Option[] }; urls: { create: string } }
>;
export type UnitForm = {
    record: {
        id: number | null;
        code: string | null;
        name: string | null;
        is_active: boolean;
    };
    urls: { back: string };
};

export type SupplierRow = {
    id: number;
    code: string;
    name: string;
    contact_name: string | null;
    phone: string | null;
    city: string | null;
    payment_term: string | null;
    receipts_count: number;
    is_active: boolean;
    edit_url: string;
};
export type SupplierList = MasterList<
    SupplierRow,
    {
        options: { statuses: Option[] };
        urls: { create: string; export: string };
    }
>;
export type SupplierForm = {
    record: {
        id: number | null;
        code: string | null;
        name: string | null;
        contact_name: string | null;
        phone: string | null;
        email: string | null;
        address: string | null;
        city: string | null;
        npwp: string | null;
        payment_term_days: number | null;
        notes: string | null;
        is_active: boolean;
    };
    urls: { back: string };
};

export type CourierService = { code: string; name: string };
export type CourierRow = {
    id: number;
    code: string;
    name: string;
    services: CourierService[];
    pickup_cutoff: string | null;
    contact_name: string | null;
    contact_phone: string | null;
    is_active: boolean;
    edit_url: string;
};
export type CourierList = MasterList<
    CourierRow,
    {
        options: { statuses: Option[] };
        urls: { create: string; export: string };
    }
>;
export type CourierForm = {
    record: {
        id: number | null;
        code: string | null;
        name: string | null;
        tracking_url: string | null;
        shopee_logistics_channel_id: string | null;
        contact_name: string | null;
        contact_phone: string | null;
        notes: string | null;
        pickup_cutoff: string | null;
        services: CourierService[];
        is_active: boolean;
    };
    urls: { back: string };
};

export type WarehouseRow = {
    id: number;
    code: string;
    name: string;
    supply: string | null;
    /** Ringkasan alur penerimaan bila bukan bawaan, cth. "Koli · bin wajib". */
    receiving: string | null;
    location: string | null;
    pic_name: string | null;
    phone: string | null;
    zones_count: number;
    racks_count: number;
    locations_count: number;
    is_active: boolean;
    zones_url: string;
    racks_url: string;
    locations_url: string;
    edit_url: string;
};
export type WarehouseList = MasterList<
    WarehouseRow,
    {
        options: { statuses: Option[] };
        urls: { create: string; labels: string };
    }
>;
export type WarehouseForm = {
    record: {
        id: number | null;
        code: string | null;
        name: string | null;
        pic_name: string | null;
        phone: string | null;
        address: string | null;
        city: string | null;
        province: string | null;
        postal_code: string | null;
        supply_warehouse_id: number | null;
        supply_stock_percent: number;
        receiving_bin_required: boolean;
        /** Label koli (hanya gudang koli): none = koli alat hitung, print = Optima cetak QR, scan = scan QR yang sudah ada. */
        carton_label: CartonLabelMode;
        /** Simpan sebagai: pcs (koli dibuka saat diterima) atau whole (koli utuh di rak). */
        carton_storage: "pcs" | "whole";
        /** Naik rak: direct (bin di dokumen) atau staged (Area Terima lalu scan rak di Android). */
        receiving_putaway: PutawayMode;
        receiving_approval: boolean;
        putaway_rack_scan: RackScanMode;
        notes: string | null;
        is_active: boolean;
    };
    options: {
        supply: WarehouseOption[];
        carton_labels: {
            value: CartonLabelMode;
            label: string;
            hint: string;
        }[];
        carton_storages: {
            value: "pcs" | "whole";
            label: string;
            hint: string;
        }[];
        putaway_modes: { value: PutawayMode; label: string; hint: string }[];
        rack_scans: { value: RackScanMode; label: string; hint: string }[];
    };
    urls: { back: string };
};

export type ZoneRow = {
    id: number;
    code: string;
    name: string;
    warehouse: string;
    type: string;
    moving_area: "fast" | "slow" | "dead" | null;
    moving_area_label: string | null;
    racks_count: number;
    sort_order: number | null;
    is_active: boolean;
    show_url: string;
    label_url: string;
    racks_url: string;
    add_rack_url: string;
    edit_url: string;
};
export type ZoneList = MasterList<
    ZoneRow,
    {
        options: { warehouses: WarehouseOption[]; types: Option[] };
        urls: {
            create: string;
            import: string;
            labels_all: string;
            labels: string;
        };
    }
>;
export type ZoneForm = {
    record: {
        id: number | null;
        warehouse_id: number | null;
        code: string | null;
        name: string | null;
        type: string;
        sort_order: number | null;
        moving_area: string | null;
        description: string | null;
        is_active: boolean;
    };
    options: {
        warehouses: WarehouseOption[];
        types: Option[];
        moving_areas: Option[];
    };
    urls: { back: string };
};

export type RackRow = {
    id: number;
    code: string;
    name: string | null;
    warehouse: string;
    zone: string;
    levels: number;
    locations_count: number;
    sort_order: number | null;
    is_active: boolean;
    show_url: string;
    label_url: string;
    locations_url: string;
    add_location_url: string;
    edit_url: string;
};
export type RackList = MasterList<
    RackRow,
    {
        options: {
            warehouses: WarehouseOption[];
            zones: { id: number; label: string }[];
        };
        urls: {
            create: string;
            import: string;
            labels_all: string;
            labels: string;
        };
    }
>;
export type RackForm = {
    record: {
        id: number | null;
        warehouse_zone_id: number | null;
        code: string | null;
        name: string | null;
        levels: number;
        sort_order: number | null;
        description: string | null;
        is_active: boolean;
        locations_count: number;
    };
    options: { zones: { id: number; group: string; label: string }[] };
    urls: { back: string };
};

export type LocationRow = {
    id: number;
    code: string;
    path: string;
    level: number | null;
    position: number | null;
    type: string;
    capacity: string | null;
    is_active: boolean;
    label_url: string;
    edit_url: string;
};
export type LocationList = MasterList<
    LocationRow,
    {
        options: {
            warehouses: WarehouseOption[];
            racks: { id: number; label: string }[];
            statuses: Option[];
        };
        urls: {
            create: string;
            import: string;
            export: string;
            labels_all: string | null;
            labels: string;
            quick_print: string;
        };
        quick_print: {
            fields: Record<string, string | number>;
            per_sheet: number;
        };
    }
>;
export type LocationForm = {
    record: {
        id: number | null;
        warehouse_rack_id: number | null;
        code: string | null;
        level: number | null;
        position: number | null;
        type: string;
        max_qty: number | null;
        max_weight_kg: number | null;
        is_active: boolean;
    };
    options: {
        racks: { id: number; group: string; label: string; levels: number }[];
        types: Option[];
    };
    urls: { back: string };
};

export type ProductRow = {
    id: number;
    sku: string;
    name: string;
    image: string | null;
    category: string | null;
    brand: string | null;
    has_variants: boolean;
    variants_count: number;
    unit: string | null;
    is_active: boolean;
    label_url: string;
    edit_url: string;
};
export type ProductList = MasterList<
    ProductRow,
    {
        options: { categories: string[]; statuses: Option[] };
        urls: {
            create: string;
            export: string;
            labels: string;
            bulk_update: string | null;
            import: string | null;
        };
    }
>;
export type ProductVariantForm = {
    id: number | null;
    sku: string | null;
    name: string | null;
    barcode: string | null;
    weight_gram: number | null;
    length_cm: string | null;
    width_cm: string | null;
    height_cm: string | null;
    min_stock: number | null;
    pcs_per_carton: number | null;
    is_active: boolean;
};
export type ProductForm = {
    record: {
        id: number | null;
        sku: string | null;
        name: string | null;
        category: string | null;
        brand: string | null;
        unit_id: number | null;
        description: string | null;
        notes: string | null;
        has_variants: boolean;
        is_active: boolean;
        variants: ProductVariantForm[];
        images: { id: number; url: string; is_primary: boolean }[];
    };
    options: {
        units: { id: number; label: string }[];
        categories: string[];
        max_images: number;
    };
    return_order: { id: number; number: string } | null;
    urls: { back: string };
};

export type BundleRow = {
    id: number;
    sku: string;
    name: string;
    barcode: string | null;
    items: { qty: number; sku: string | null; name: string | null }[];
    price: number;
    available: number;
    is_active: boolean;
    label_url: string;
    edit_url: string;
};
export type BundleList = MasterList<
    BundleRow,
    {
        warehouse: { id: number; code: string } | null;
        options: { warehouses: WarehouseOption[]; statuses: Option[] };
        urls: {
            create: string;
            export: string;
            labels: string;
            import: string | null;
        };
    }
>;
export type BundleForm = {
    record: {
        id: number | null;
        sku: string | null;
        name: string | null;
        barcode: string | null;
        description: string | null;
        price: number | null;
        is_active: boolean;
        items: { product_variant_id: number; qty: number }[];
    };
    options: { variants: { id: number; label: string }[] };
    map: string | null;
    urls: { back: string };
};

/* ---------- Dokumen Inventori (fase 3c) ---------- */

export type DocStatus = {
    key: string;
    label: string;
    color: "slate" | "emerald" | "amber" | "rose" | string;
    hint: string;
};

export type VariantOption = {
    id: number;
    sku: string;
    barcode: string | null;
    aliases: string[];
    label: string;
    per?: number | null;
};
export type LocationOption = {
    id: number;
    warehouse_id: number;
    code: string;
    active?: boolean;
};

/** Ringkasan barang sebuah dokumen untuk kolom "Barang" di daftar: SKU digabung per varian, urut qty terbesar. */
export type DocItemsSummary = {
    items: { sku: string; name: string; qty: number }[];
    /** Jumlah SKU berbeda di dokumen. */
    count: number;
    /** SKU yang tidak ikut dikirim API karena melewati batas. */
    more: number;
};
export type ReceiptRow = {
    id: number;
    number: string;
    date: string;
    supplier: string | null;
    reference: string | null;
    warehouse: string | null;
    received: number;
    damaged: number;
    items: DocItemsSummary;
    status: DocStatus;
    is_draft: boolean;
    url: string;
    edit_url: string;
};
export type ReceiptList = {
    query: Query;
    filtered: boolean;
    options: {
        statuses: Option[];
        suppliers: { id: number; name: string }[];
        warehouses: { id: number; code: string; name: string }[];
    };
    rows: ReceiptRow[];
    pagination: Pagination;
    urls: { create: string; export: string };
    can: { create: boolean };
};
export type ReceiptItemInput = {
    product_variant_id: string;
    warehouse_location_id: string;
    qty_ordered: string;
    qty_received: string;
    qty_damaged: string;
    notes: string;
    /** Baris koli (tombol koli di baris): isi tiap koli boleh berbeda + pcs lepas; qty_received = totalnya. */
    unit?: "pcs" | "carton";
    carton_qtys?: string[];
    loose_qty?: string;
    /** Kode QR tiap koli (gudang bermode scan QR koli), sejajar dengan carton_qtys. */
    carton_codes?: string[] | null;
};
export type ReceiptForm = {
    locked: boolean;
    message?: string;
    redirect?: string;
    record: {
        id: number | null;
        number: string | null;
        example_number: string;
        supplier_id: number | null;
        warehouse_id: number | null;
        receipt_date: string;
        supplier_reference: string | null;
        notes: string | null;
        attachment_url: string | null;
        items: ReceiptItemInput[];
    };
    options: {
        suppliers: { id: number; label: string }[];
        warehouses: {
            id: number;
            label: string;
            carton_label: CartonLabelMode;
            bin_required: boolean;
        }[];
        locations: LocationOption[];
        variants: VariantOption[];
        defaults: [number, number, [number, number | null][]][];
        today: string;
    };
    can: { receive: boolean };
    urls: { back: string; list: string };
};
export type ReceiptDetail = {
    receipt: {
        id: number;
        number: string;
        status: DocStatus;
        is_draft: boolean;
        date: string;
        supplier: { name: string; code: string };
        warehouse: { id: number; code: string; name: string };
        reference: string | null;
        attachment: { url: string; label: string } | null;
        creator: string | null;
        created_at: string;
        receiver: string | null;
        received_at: string | null;
        movement: { number: string; url: string | null } | null;
        damaged_url: string | null;
        notes: string | null;
        totals: { ordered: number; received: number; damaged: number };
        has_ordered: boolean;
        has_cartons: boolean;
        cartons_total: number;
        carton_label: CartonLabelMode;
        requires_approval: boolean;
        stages_putaway: boolean;
        rack_scan: RackScanMode;
        approval: {
            submitter: string | null;
            submitted_at: string | null;
            approver: string | null;
            approved_at: string | null;
            note: string | null;
            rejected: boolean;
        } | null;
    };
    /** Putaway terpisah: sisa koli & pcs di Area Terima (null bila gudang naik rak langsung atau belum diterima). */
    putaway: PutawayPending | null;
    racks: { id: number; code: string }[];
    items: {
        no: number;
        sku: string;
        product: string;
        name: string | null;
        unit: string | null;
        qty_ordered: number | null;
        qty_received: number;
        qty_damaged: number;
        cartons: string | null;
        carton_codes: string[] | null;
        variance: number | null;
        location: string | null;
        notes: string | null;
    }[];
    /** Koli berlabel yang tercatat saat diterima (kosong bila gudang tidak melabeli koli). */
    cartons: CartonRow[];
    can: {
        edit: boolean;
        delete: boolean;
        receive: boolean;
        approve: boolean;
        putaway: boolean;
    };
    urls: {
        list: string;
        edit: string;
        labels: string | null;
        cartons: string | null;
    };
    history: ActivityHistoryData;
};
export type PutawayMode = "direct" | "staged";
export type RackScanMode = "required" | "list" | "optional";
/** Sisa putaway satu dokumen: Penerimaan dari supplier atau Transfer masuk (receipt.type). */
export type PutawayPending = {
    receipt: {
        id: number;
        type: "receipt" | "transfer";
        number: string;
        status: string;
        status_label: string;
        rack_scan: RackScanMode;
        warehouse: { id: number; code: string };
        area: string | null;
        subtitle: string | null;
        received_at: string | null;
        url: string | null;
        mobile_url: string | null;
    };
    cartons: {
        id: number;
        code: string;
        sku: string;
        name: string;
        qty: number;
        suggested: string | null;
        suggested_id: number | null;
    }[];
    items: {
        id: number;
        variant_id: number;
        sku: string;
        barcode: string | null;
        name: string;
        qty_received: number;
        qty_putaway: number;
        loose_total: number;
        loose_remaining: number;
        suggested: { id: number; code: string } | null;
        cartons_pending: number;
    }[];
    remaining: number;
    done: number;
    total: number;
    /** Ada sisa yang punya saran rak dan gudang tidak mewajibkan scan: tombol "Taruh semua ke rak saran". */
    suggest_all: boolean;
};

/* ---------- Koli berlabel ---------- */
export type CartonLabelMode = "none" | "print" | "scan";
export type CartonStatus = {
    key: "pending" | "stored" | "opened" | "empty" | "broken_down" | "shipped";
    label: string;
    color: string;
    hint: string;
};
export type CartonRow = {
    id: number;
    code: string;
    sku: string;
    name: string;
    variant_id: number;
    warehouse: { id: number; code: string; name: string };
    location: { id: number; code: string } | null;
    qty_initial: number;
    qty_current: number;
    status: CartonStatus;
    source: string;
    reference: string | null;
    receipt: { id: number; number: string; url: string | null } | null;
    received_at: string | null;
    transfer: { id: number; number: string; url: string | null } | null;
    is_active: boolean;
    url: string;
    qr_url: string;
};
export type CartonEventRow = {
    id: number;
    at: string | null;
    type: { key: string; label: string; color: string };
    qty_delta: number;
    qty_after: number;
    from: string | null;
    to: string | null;
    reference: string | null;
    notes: string | null;
    user: string | null;
};
export type CartonDetail = {
    carton: CartonRow & {
        notes: string | null;
        creator: string | null;
        created_at: string | null;
    };
    events: CartonEventRow[];
    locations: { id: number; code: string }[];
    can: { take: boolean; move: boolean; print: boolean };
    urls: {
        list: string;
        labels: string | null;
        stock_card: string | null;
        bin: string | null;
    };
};
export type CartonList = {
    query: Query;
    filtered: boolean;
    options: {
        warehouses: { id: number; code: string; name: string }[];
        statuses: Option[];
    };
    summary: { stored: number; opened: number; pcs: number; no_bin: number };
    rows: CartonRow[];
    pagination: Pagination;
    urls: {
        import: string | null;
        labels: string | null;
        receipts: string | null;
    };
    can: { manage: boolean };
};

export type TransferSuggestionRow = {
    sku: string;
    name: string;
    urgent: boolean;
    available: number;
    transit: number;
    min: number | null;
    max: number | null;
    source_free: number;
    source_free_label: string | null;
    qty: number;
    qty_label: string | null;
};
export type TransferRow = {
    id: number;
    number: string;
    /** Nomor surat jalan (SJ-…), dibuat otomatis dari nomor transfer. */ delivery_note: string;
    delivery_note_url: string;
    date: string;
    from: string | null;
    to: string | null;
    qty: number;
    items: DocItemsSummary;
    status: DocStatus;
    creator: string | null;
    /** Nomor Permintaan Barang yang dipenuhi transfer ini. */ requests: string[];
    /** Kiriman masuk Dalam Perjalanan ke gudang user yang boleh ia terima (tombol Terima di baris). */
    can_receive: boolean;
    url: string;
};
export type TransferList = {
    query: Query;
    filtered: boolean;
    /** Jumlah per status + `inbox` = Dalam Perjalanan ke gudang user (perlu diterima). */
    counts: Record<string, number>;
    options: {
        statuses: Option[];
        warehouses: WarehouseOption[];
        destinations: WarehouseOption[];
        sources: Option[];
        creators: { id: number; name: string }[];
    };
    suggestions: {
        warehouse: { id: number; code: string };
        supply: string;
        create_url: string | null;
        rows: TransferSuggestionRow[];
    }[];
    rows: TransferRow[];
    pagination: Pagination;
    urls: { create: string };
    can: { create: boolean };
};
export type TransferItemInput = {
    product_variant_id: string;
    from_location_id: string;
    to_location_id: string;
    qty: string | number;
    notes: string;
    carton_code?: string;
    carton_sku?: string;
    /** Baris Permintaan Barang yang dipenuhi baris ini (form dibuka dari PB). */
    stock_request_item_id?: string;
    request_number?: string;
    request_remaining?: number;
};
export type TransferForm = {
    record: {
        from_warehouse_id: number | null;
        to_warehouse_id: number | null;
        transfer_date: string;
        items: TransferItemInput[];
    };
    held_order: { number: string; url: string } | null;
    /** Permintaan Barang yang sedang dipenuhi (?request=1,2); null bila transfer biasa. */
    requests:
        { id: number; number: string; url: string; remaining: number }[] | null;
    /** ?request= diisi tapi permintaannya tidak bisa digabung / tidak ditemukan. */
    request_invalid: boolean;
    /** Baris diisi dari tampilan Permintaan per SKU (jumlah pilihan petugas dibagi otomatis ke PB). */
    request_by_sku?: boolean;
    /** Jumlah per SKU dari tampilan Per SKU yang melebihi sisa PB dan tidak ikut jadi baris. */
    sku_excess?: {
        variant_id: number;
        sku: string;
        qty: number;
        allocated: number;
    }[];
    options: {
        sources: { id: number; label: string }[];
        destinations: { id: number; label: string }[];
        locations: LocationOption[];
        defaults: [number, number, [number, number | null][]][];
        variants: VariantOption[];
        today: string;
    };
    urls: { back: string };
};
export type TransferDetail = {
    transfer: {
        id: number;
        number: string;
        /** Nomor surat jalan (SJ-…), dibuat otomatis dari nomor transfer. */
        delivery_note_number: string;
        status: DocStatus;
        is_sent: boolean;
        /** Sudah diterima gudang tujuan (Menunggu Putaway atau Selesai). */
        is_received: boolean;
        awaits_putaway: boolean;
        from: { id: number; code: string; name: string };
        to: { id: number; code: string; name: string };
        date: string;
        reference: string | null;
        creator: string | null;
        created_at: string;
        receiver: string | null;
        received_at: string | null;
        completed_at: string | null;
        cancelled_at: string | null;
        cancel_reason: string | null;
        movements: { number: string; url: string }[];
        notes: string | null;
    };
    items: {
        id: number;
        variant_id: number;
        sku: string;
        product: string;
        name: string | null;
        notes: string | null;
        unit: string | null;
        from_location: string | null;
        to_location: string | null;
        to_location_id: number | null;
        qty: number;
        qty_label: string | null;
        /** Koli utuh yang dikirim di baris ini (gudang koli). */
        carton: {
            id: number;
            code: string;
            status: string;
            url: string | null;
        } | null;
        /** Permintaan Barang yang dipenuhi baris ini. */
        request: { id: number; number: string; url: string | null } | null;
        received_qty: number | null;
        lost_url: string | null;
        /** Isi per koli bawaan SKU: nilai awal rincian koli × isi saat menerima di gudang berlabel koli. */
        per: number | null;
        qty_putaway: number;
        /** Koli yang masuk gudang tujuan lewat baris ini (tiba utuh / dibuat dari rincian pcs saat Terima). */
        arrived_cartons: {
            id: number;
            code: string;
            qty: number;
            status: string;
            url: string | null;
        }[];
    }[];
    receiving: boolean;
    /** Gudang tujuan mewajibkan bin untuk setiap baris yang diterima (setelan "Lokasi bin wajib diisi"); tidak berlaku bila stok ke Area Terima dulu. */
    bin_required: boolean;
    /** Bin utama lokasi tetap tiap SKU di gudang tujuan: [id varian => id bin], isi otomatis baris tanpa bin saat menerima. */
    suggested_bins: Record<string, number>;
    /** Alur gudang tujuan saat menerima. */
    destination: {
        stages_putaway: boolean;
        labels_cartons: boolean;
        scans_cartons: boolean;
        stores_whole_cartons: boolean;
        area: string | null;
    };
    locations: { id: number; code: string }[];
    /** Ringkasan permintaan yang dipenuhi transfer ini ("Memenuhi PB-..."). */
    requests: { id: number; number: string; url: string }[];
    /** Putaway terpisah di gudang tujuan: sisa koli & pcs di Area Terima (null bila transfer tidak lewat Area Terima). */
    putaway: PutawayPending | null;
    racks: { id: number; code: string }[];
    can: { cancel: boolean; putaway: boolean };
    urls: {
        list: string;
        delivery_note: string;
        /** Surat jalan yang langsung membuka dialog cetak (?print=1). */ delivery_note_print: string;
        labels: string | null;
        cartons: string | null;
    };
    history: ActivityHistoryData;
};

// ---- Fase 3c-2: Penyesuaian Stok ----
export type AdjustmentRow = {
    id: number;
    number: string;
    date: string;
    warehouse: string | null;
    reason: string;
    reference: string | null;
    plus: number;
    minus: number;
    status: DocStatus;
    is_draft: boolean;
    creator: string | null;
    url: string;
    edit_url: string;
};
export type AdjustmentList = {
    query: Query;
    filtered: boolean;
    counts: Record<string, number> & { all: number };
    options: {
        statuses: Option[];
        reasons: Option[];
        warehouses: { id: number; code: string; name: string }[];
    };
    rows: AdjustmentRow[];
    pagination: Pagination;
    urls: { create: string; export: string };
    can: { create: boolean };
};
export type AdjustmentItemInput = {
    product_variant_id: string;
    warehouse_location_id: string;
    qty: string | number;
    notes: string;
};
export type AdjustmentForm = {
    locked: boolean;
    message?: string;
    redirect?: string;
    record: {
        id: number | null;
        number: string | null;
        warehouse_id: number | null;
        adjustment_date: string;
        reason: string | null;
        reference: string | null;
        notes: string | null;
        items: AdjustmentItemInput[];
    };
    options: {
        warehouses: { id: number; label: string }[];
        reasons: Option[];
        locations: LocationOption[];
        variants: VariantOption[];
        balances: Record<string, number>;
        today: string;
    };
    urls: { back: string };
};
export type AdjustmentDetail = {
    adjustment: {
        id: number;
        number: string;
        status: DocStatus;
        is_open: boolean;
        date: string;
        warehouse: { id: number; code: string; name: string };
        reason: string;
        reference: string | null;
        notes: string | null;
        movement: { number: string; url: string | null } | null;
        creator: string | null;
        created_at: string;
        submitter: string | null;
        submitted_at: string | null;
        approver: string | null;
        approved_at: string | null;
        rejecter: string | null;
        rejected_at: string | null;
        rejection_reason: string | null;
        totals: { plus: number; minus: number };
    };
    items: {
        no: number;
        sku: string;
        product: string;
        name: string | null;
        unit: string | null;
        location: string | null;
        before: number | null;
        qty: number;
        after: number | null;
        notes: string | null;
    }[];
    can: {
        edit: boolean;
        delete: boolean;
        submit: boolean;
        recall: boolean;
        approve: boolean;
        reject: boolean;
    };
    urls: { list: string; edit: string };
    history: ActivityHistoryData;
};

// ---- Stok Rusak (fase 3c-2b) ----
export type DamagedType = { key: string; label: string; hint: string | null };
export type DamagedCreateItem = { type: string; label: string; url: string };
export type DamagedWarehouse = { id: number; code: string; name: string };
export type DamagedBalanceRow = {
    id: number;
    variant_id: number;
    sku: string;
    product: string;
    name: string | null;
    unit: string | null;
    warehouse: string;
    warehouse_id: number;
    qty: number;
    ledger_url: string;
    actions: DamagedCreateItem[];
};
export type DamagedBalanceList = {
    query: Query;
    filtered: boolean;
    summary: { qty: number; skus: number; in: number; out: number };
    drafts: number;
    options: { warehouses: DamagedWarehouse[] };
    create_menu: DamagedCreateItem[];
    rows: DamagedBalanceRow[];
    pagination: Pagination;
    urls: { export: string; drafts: string; intake: string | null };
};
export type DamagedLedgerRow = {
    id: number;
    date: string;
    type: DamagedType;
    reference: string | null;
    source_url: string | null;
    sku: string;
    product: string;
    name: string | null;
    warehouse: string;
    in: number;
    out: number;
    notes: string | null;
    creator: string | null;
};
export type DamagedLedgerList = {
    query: Query;
    filtered: boolean;
    options: { types: Option[]; warehouses: DamagedWarehouse[] };
    create_menu: DamagedCreateItem[];
    rows: DamagedLedgerRow[];
    pagination: Pagination;
    urls: { export: string };
};
export type DamagedDocumentRow = {
    id: number;
    number: string;
    date: string;
    type: DamagedType;
    warehouse: string | null;
    recipient: string | null;
    reference: string | null;
    lines: number;
    qty: number;
    status: DocStatus;
    is_draft: boolean;
    can_edit: boolean;
    creator: string | null;
    url: string;
    edit_url: string;
};
export type DamagedDocumentList = {
    query: Query;
    filtered: boolean;
    options: {
        types: Option[];
        statuses: Option[];
        warehouses: DamagedWarehouse[];
    };
    create_menu: DamagedCreateItem[];
    rows: DamagedDocumentRow[];
    pagination: Pagination;
    urls: { export: string };
};
export type DamagedItemInput = {
    /** leftover = sisa bahan rework: source damaged (kembali ke stok rusak) atau scrap (dibuang). */
    role: "input" | "output" | "leftover";
    source: "good" | "damaged" | "scrap";
    product_variant_id: string;
    from_location_id: string;
    to_location_id: string;
    qty: string | number;
    notes: string;
};
export type DamagedDocumentForm = {
    locked: boolean;
    message?: string;
    redirect?: string;
    type: string;
    meta: { label: string; hint: string; permission: string };
    record: {
        id: number | null;
        number: string | null;
        warehouse_id: number | null;
        document_date: string;
        supplier_id: number | null;
        recipient: string | null;
        reference: string | null;
        notes: string | null;
        items: DamagedItemInput[];
        prefill_variant: string | null;
    };
    options: {
        warehouses: { id: number; label: string }[];
        suppliers: { id: number; label: string }[];
        locations: LocationOption[];
        variants: VariantOption[];
        /** Saldo rusak per gudang → per varian. Kosong dikirim sebagai array. */
        damaged: Record<string, Record<string, number>> | never[];
        today: string;
    };
    can: { approve: boolean };
    urls: { back: string };
};
export type DamagedDetailItem = {
    no: number;
    sku: string;
    product: string;
    name: string | null;
    unit: string | null;
    role: "input" | "output" | "leftover";
    source: string;
    is_output: boolean;
    from_location: string | null;
    to_location: string | null;
    qty: number;
    notes: string | null;
};
export type DamagedDocumentDetail = {
    document: {
        id: number;
        number: string;
        type: DamagedType;
        status: DocStatus;
        is_draft: boolean;
        date: string;
        warehouse: DamagedWarehouse;
        reference: string | null;
        recipient: { label: string; name: string | null } | null;
        movement: { number: string; url: string | null } | null;
        creator: string | null;
        created_at: string;
        approver: string | null;
        approved_at: string | null;
        notes: string | null;
        effect: string | null;
    };
    inputs: DamagedDetailItem[];
    outputs: DamagedDetailItem[];
    leftovers: DamagedDetailItem[];
    /** Neraca rework (hanya jenis assembly). */
    summary: {
        damaged_in: number;
        good_in: number;
        output: number;
        kept: number;
        scrap: number;
        unaccounted: number;
    } | null;
    can: { edit: boolean; delete: boolean; approve: boolean };
    urls: { list: string; edit: string };
    history: ActivityHistoryData;
};

// ---- Stock Opname, Transfer Lokasi manual, SKU per Gudang (fase 3c-3) ----
export type CountRow = {
    id: number;
    number: string;
    date: string;
    warehouse: string | null;
    scope: string;
    counted: number;
    lines: number;
    creator: string | null;
    status: DocStatus;
    is_draft: boolean;
    url: string;
    sheet_url: string;
};
export type CountList = {
    query: Query;
    filtered: boolean;
    options: { statuses: Option[]; warehouses: DamagedWarehouse[] };
    rows: CountRow[];
    pagination: Pagination;
    urls: { export: string };
    can: { create: boolean };
};
export type CountNewForm = {
    record: { warehouse_id: number | null; count_date: string };
    options: {
        warehouses: { id: number; label: string }[];
        zones: { id: number; warehouse_id: number; text: string }[];
        scopes: Option[];
        today: string;
        example_number: string;
    };
    urls: { back: string };
};
export type CountLine = {
    id: number | null;
    product_variant_id: number | string;
    sku?: string;
    barcode?: string | null;
    label?: string;
    unit?: string | null;
    warehouse_location_id: number | string | null;
    location_code?: string | null;
    system_qty?: number;
    current_qty?: number;
    counted_qty: number | string | null;
    target_location_id: number | string | null;
    notes: string | null;
};
export type CountVariant = {
    id: number;
    sku: string;
    barcode: string | null;
    aliases: string[];
    label: string;
    unit: string | null;
};
export type CountDetail = {
    count: {
        id: number;
        number: string;
        status: DocStatus;
        is_draft: boolean;
        date: string;
        warehouse: DamagedWarehouse;
        scope: string;
        notes: string | null;
        creator: string | null;
        created_at: string;
        poster: string | null;
        posted_at: string | null;
        movement: { number: string; url: string | null } | null;
        summary: {
            total: number;
            counted: number;
            plus: number;
            minus: number;
        };
    };
    can: { edit: boolean; post: boolean; delete: boolean };
    urls: { list: string; sheet: string; sheet_with_system: string };
    /** Hanya saat draft. */
    sheet?: {
        lines: CountLine[];
        scope_locations: { id: number; code: string }[];
        bins: { id: number; code: string }[];
        allow_unbinned: boolean;
        variants: CountVariant[];
    };
    /** Hanya saat sudah diposting. */
    items?: {
        no: number;
        location: string | null;
        sku: string;
        product: string;
        name: string | null;
        unit: string | null;
        system_qty: number;
        counted_qty: number | null;
        variance: number | null;
        target: string | null;
        notes: string | null;
    }[];
};
export type ManualMovementForm = {
    type: string;
    meta: { label: string; hint: string };
    record: { warehouse_id: number | null; movement_date: string };
    options: {
        warehouses: { id: number; label: string }[];
        locations: LocationOption[];
        variants: VariantOption[];
        today: string;
    };
    urls: { back: string };
};
export type SkuSettingBin = { location_id: string; capacity: string };
export type SkuSettingRow = {
    id: number;
    sku: string;
    label: string;
    qty: number;
    carton_label: string | null;
    bins_now: string[];
    fixed: SkuSettingBin[];
    min_qty: number | null;
    max_qty: number | null;
    min_default: number | null;
};
export type SkuSettingsPage = {
    query: Query;
    warehouse: {
        id: number;
        code: string;
        name: string;
        has_supply: boolean;
    } | null;
    options: {
        warehouses: { id: number; label: string }[];
        locations: { value: string; text: string }[];
        filters: Option[];
    };
    rows: SkuSettingRow[];
    pagination: Pagination;
    urls: { import: string };
    can: { edit: boolean };
};

/* ---------- Laporan (fase 4a) ---------- */

export type ReportTone = "rose" | "amber" | "emerald" | "sky" | "muted" | null;

/** Satu sel tabel laporan: teks + hiasan opsional, dirender komponen yang sama untuk semua laporan. */
export type ReportCell = {
    text: string;
    sub?: string | null;
    tone?: ReportTone;
    mono?: boolean;
    bold?: boolean;
    href?: string | null;
    title?: string | null;
    unit?: string | null;
    prefix?: string | null;
    truncate?: boolean;
    badge?: { label: string; color: string };
    link?: { label: string; href: string | null };
    action?: { href: string; title: string } | null;
};

export type ReportFilter = {
    type: "search" | "select" | "date" | "number" | "check";
    name: string;
    value: string | boolean;
    placeholder?: string;
    label?: string;
    options?: { value: string; text: string }[];
    width?: string;
    clears?: string[];
    max?: string | number | null;
    min?: number;
    prefix?: string;
    suffix?: string;
};

export type ReportCard = {
    label: string;
    value: string;
    hint?: string | null;
    tone?: string | null;
    sub?: string | null;
    unit?: string | null;
    href?: string | null;
    active?: boolean;
    link?: { label: string; href: string } | null;
    info?: boolean;
    small?: boolean;
};

export type ReportColumn = {
    key: string;
    label: string;
    align?: "right";
    hint?: string;
};
export type ReportTab = {
    key: string;
    label: string;
    icon: string;
    href: string;
};
export type ReportMenuItem = {
    key: string;
    label: string;
    description: string;
    icon: string;
    href: string;
};
export type ReportIndex = {
    groups: { heading: string; items: ReportMenuItem[] }[];
};

export type ReportPage = {
    report: {
        key: string;
        title: string;
        icon: string;
        description: string;
        note: string | null;
        submit_label: string;
    };
    tabs: ReportTab[];
    actions: { label: string; icon: string; href: string }[];
    filters: ReportFilter[];
    filtered: boolean;
    cards: ReportCard[];
    columns: ReportColumn[];
    rows: Record<string, ReportCell>[];
    pagination: Pagination;
    empty: { title: string; description: string };
    query: Query;
    urls: { export: string; index: string };
};

/* ---------- Marketplace (fase 4b-1) ---------- */

export type MarketplacePlatform = "shopee" | "tiktok";

export type SyncProductsButton = { url: string; title: string } | null;

export type MarketplaceShopRow = {
    key: string;
    id: number;
    platform: MarketplacePlatform;
    platform_name: string;
    seller_center: string;
    name: string;
    meta: string;
    environment: "Test" | "Live" | null;
    status: { key: string; label: string };
    is_active: boolean;
    warehouse_id: number | null;
    warehouse_label: string | null;
    warehouse_missing: string | null;
    stock_push: boolean;
    process_orders: boolean;
    open_orders: number;
    authorization_until: string | null;
    authorization_warn: boolean;
    last_error: string | null;
    access_until: string | null;
    refresh_until: string | null;
    refresh_warn: boolean;
    synced_human: string | null;
    mappings_count: number;
    unmapped_count: number;
    stock_error_count: number;
    stock_error_hint: { title: string; body: string; next: string } | null;
    syncable: boolean;
    can: { connect: boolean; sync: boolean };
    urls: {
        mappings: string;
        failed_mappings: string;
        update: string;
        refresh: string;
        sync: string;
        destroy: string;
        order_processing: string;
    };
};

export type MarketplaceShopsPage = {
    platforms: {
        key: MarketplacePlatform;
        label: string;
        can_connect: boolean;
        count: number;
    }[];
    platform: MarketplacePlatform | null;
    total: number;
    attention: number;
    statuses: Option[];
    connect: {
        default: MarketplacePlatform;
        configured: Record<MarketplacePlatform, boolean>;
        actions: Partial<Record<MarketplacePlatform, string>>;
        shopee_environment: string;
        settings_url: string | null;
    } | null;
    warehouses: { id: number; label: string }[];
    rows: MarketplaceShopRow[];
    can: { settings: boolean; super_admin: boolean };
    sync_products: SyncProductsButton;
    urls: { products: string; settings: string };
    filtered: boolean;
    query: Query;
};

export type ProductStatusBreakdown = {
    own: number;
    supply: number;
    transit: number;
    held: number;
    pushable: number;
    has_supply: boolean;
};

export type ProductStatusCell = {
    state: "none" | "ok" | "error";
    error: string | null;
    pushed: number | null;
    pushed_human: string | null;
    breakdown: ProductStatusBreakdown | null;
    listings: number;
};

export type ProductStatusRow = {
    id: number;
    sku: string;
    name: string;
    cells: Record<string, ProductStatusCell>;
};

export type ProductStatusPage = {
    type: "variant" | "bundle";
    platforms: MarketplacePlatform[];
    platform: MarketplacePlatform | null;
    shop_key: string | null;
    columns: {
        key: string;
        platform: MarketplacePlatform;
        name: string;
        test: boolean;
        mappings_url: string;
    }[];
    summary: { total: number; linked: number; unlinked: number; error: number };
    statuses: Option[];
    rows: ProductStatusRow[];
    pagination: Pagination;
    urls: { export: string };
    sync_products: SyncProductsButton;
    filtered: boolean;
    query: Query;
};

export type SyncLogTime = { text: string; title: string; human: string };

export type SyncLogRow = {
    id: number;
    time: SyncLogTime;
    platform: MarketplacePlatform;
    shop: string;
    part: string;
    trigger: string;
    ok: boolean;
    summary: string | null;
    error: string | null;
    duration: string;
};

export type SyncPushRow = {
    id: number;
    time: SyncLogTime;
    platform: MarketplacePlatform;
    shop: string;
    type: string;
    order_id: string | null;
    status: { key: string; label: string };
    error: string | null;
    attempts: number;
};

export type FailedJobRow = {
    id: string;
    time: SyncLogTime;
    label: string;
    error: string;
    detail: string;
};

export type SyncLogsPage = {
    tab: "logs" | "push" | "jobs";
    jobs_visible: boolean;
    health: { title: string; body: string }[];
    summary: {
        failed_today: number;
        failed_stock: number;
        failed_push: number;
        failed_jobs: number;
        last_push: { human: string; title: string } | null;
    };
    options: { shops: Option[]; parts: Option[]; statuses: Option[] };
    rows: SyncLogRow[] | SyncPushRow[] | FailedJobRow[];
    pagination: Pagination;
    can: { retry: boolean };
    urls: {
        products_error: string;
        retry_stock: string;
        retry_push: string;
        retry_job: string;
        forget_job: string;
    };
    filtered: boolean;
    query: Query;
};

export type SkuMappingProblem = {
    key: string;
    level: "danger" | "warning" | "info";
    count: number;
    title: string;
    body: string;
    actions: {
        label: string;
        href: string;
        method: "GET" | "POST";
        icon: string;
        primary: boolean;
    }[];
};

export type SkuMappingRow = {
    id: number;
    name: string;
    variation: string | null;
    ids: string;
    sku: string | null;
    removed_since: string | null;
    bundle_like: boolean;
    target: { value: string; text: string } | null;
    auto: boolean;
    stock_pushed: number | null;
    stock_pushed_human: string | null;
    stock_error: { title: string; detail: string; fix: string } | null;
    create_bundle_url: string | null;
    urls: { update: string; destroy: string; not_bundle: string };
};

export type SkuMappingField = {
    name: string;
    label: string;
    type?: string;
    inputmode?: string;
    required?: boolean;
    min?: number;
    hint?: string;
    tip?: string;
};

export type SkuMappingsPage = {
    platform: MarketplacePlatform;
    platform_name: string;
    shop: { id: number; name: string; connected: boolean };
    summary: {
        total: number;
        unmapped: number;
        failed: number;
        removed: number;
        bundleLike: number;
        mapped: number;
    };
    problems: SkuMappingProblem[];
    statuses: Option[];
    rows: SkuMappingRow[];
    pagination: Pagination;
    can: { map: boolean };
    fields: SkuMappingField[];
    urls: {
        shops: string;
        export: string;
        lookup: string;
        store: string;
        auto_match: string;
        pull: string;
    };
    filtered: boolean;
    query: Query;
};

export type ChannelVariant = {
    id: number;
    name: string;
    variant_id: string | null;
    sku: string | null;
    removed_since: string | null;
    bundle_like: boolean;
    price: number | null;
    channel_stock: number | null;
    stock_error: { title: string; detail: string; fix: string } | null;
    target: { value: string; text: string } | null;
    auto: boolean;
    optima_stock: number | null;
    update_url: string;
};

export type ChannelListing = {
    key: string;
    platform: MarketplacePlatform;
    listing_id: string;
    name: string;
    image_url: string | null;
    storefront_url: string | null;
    channel_status: string | null;
    live: boolean;
    skus: number;
    unmapped: number;
    failed: number;
    shop: { name: string; test: boolean; mappings_url: string } | null;
    can_map: boolean;
    variants: ChannelVariant[];
};

export type ChannelProductsPage = {
    platforms: Option[];
    platform: MarketplacePlatform | null;
    shops: Option[];
    shop: string | null;
    statuses: Option[];
    listing_statuses: Option[];
    summary: {
        listings: number;
        skus: number;
        unmapped: number;
        failed: number;
        removed: number;
    };
    rows: ChannelListing[];
    can: { map: boolean };
    sync_products: SyncProductsButton;
    urls: { auto_match: string; lookup: string };
    pagination: Pagination;
    filtered: boolean;
    query: Query;
};

export type CopyListingRow = {
    item_id: number;
    name: string;
    image_url: string | null;
    storefront_url: string;
    existing: number;
    sku_count: number;
    has_variants: boolean;
    variant_names: string[];
    first_sku: string | null;
    min_price: number | null;
    max_price: number | null;
    total_stock: number | null;
    channel_status: string | null;
    live: boolean;
};

export type CopyBatchRow = {
    id: number;
    created_at: string;
    from: string;
    to: string;
    total: number;
    succeeded: number;
    failed: number;
    done: boolean;
    status_label: string;
    user: string;
    url: string;
};

export type CopyProductsPage = {
    shops: Option[];
    targets: Option[];
    source: { id: number; name: string; region: string | null } | null;
    target: {
        id: number;
        name: string;
        region: string | null;
        connected: boolean;
        status_label: string;
    } | null;
    region_mismatch: boolean;
    ready: boolean;
    item_statuses: Option[];
    stock_modes: Option[];
    rows: CopyListingRow[];
    pagination: Pagination | null;
    history: CopyBatchRow[];
    can: { connect: boolean };
    sync_products: SyncProductsButton;
    urls: { shops: string; store: string };
    filtered: boolean;
    query: Query;
};

export type CopyBatchItem = {
    id: number;
    item_id: number;
    name: string;
    sku: string | null;
    source_url: string;
    status: "pending" | "running" | "success" | "failed" | string;
    status_label: string;
    target_item_id: number | null;
    target_url: string | null;
    models_count: number | null;
    message: string | null;
};

export type CopyBatchPage = {
    id: number;
    source: { id: number; name: string };
    target: { id: number; name: string };
    created_at: string;
    user: string | null;
    item_status_label: string;
    stock_mode_label: string;
    done: boolean;
    status_label: string;
    total: number;
    succeeded: number;
    failed: number;
    pending: number;
    items: CopyBatchItem[];
    can_retry: boolean;
    urls: { index: string; retry: string; channel_products: string };
};

export type MarketplaceSettingsPage = {
    tabs: {
        value: MarketplacePlatform;
        label: string;
        configured: boolean;
        shops: number;
    }[];
    tab: MarketplacePlatform | null;
    default_base_url: string;
    shopee: {
        environment: "test" | "live";
        environments: {
            value: "test" | "live";
            label: string;
            hint: string;
            host: string | null;
        }[];
        credentials: {
            env: "test" | "live";
            title: string;
            configured: boolean;
            partner_id: number | null;
            has_partner_key: boolean;
            has_push_key: boolean;
        }[];
        redirect_base_url: string | null;
        callback_url: string;
        webhook_url: string;
        last_push: {
            human: string;
            at: string;
            result: string | null;
            ok: boolean;
        } | null;
    } | null;
    tiktok: {
        configured: boolean;
        app_key: string | null;
        has_app_secret: boolean;
        service_id: string | null;
        redirect_base_url: string | null;
        callback_url: string;
        webhook_url: string;
        api_host: string;
    } | null;
    can: { shops: boolean };
    urls: {
        shops: string;
        settings_home: string;
        shopee: string;
        tiktok: string;
    };
};

export type SettingsHubPage = {
    groups: {
        heading: string;
        items: {
            label: string;
            description: string;
            route: string;
            url: string;
            icon: string;
        }[];
    }[];
};

export type ProfilePage = {
    user: {
        id: number;
        name: string;
        username: string;
        email: string;
        phone: string | null;
        initials: string;
        roles: string[];
        last_login_human: string | null;
    };
    urls: { update: string; password: string };
};

export type ActivityRow = {
    id: number;
    date: string;
    time: string;
    user: string;
    username: string | null;
    module: string;
    event: string;
    event_label: string;
    description: string;
    url: string | null;
    ip: string | null;
    user_agent: string | null;
    changes: { field: string; old: unknown; new: unknown }[];
};

export type ActivityLogsPage = {
    rows: ActivityRow[];
    pagination: Pagination;
    users: Option[];
    modules: Option[];
    events: Option[];
    filtered: boolean;
    query: Query;
};

export type PerformanceStat = {
    route: string;
    uri: string | null;
    hits: number;
    slow_hits: number;
    avg_ms: number;
    max_ms: number;
    total_ms: number;
    avg_db_ms: number;
    avg_queries: number;
};

export type SlowRequestRow = {
    id: number;
    date: string;
    time: string;
    method: string;
    route: string;
    url: string;
    user: string | null;
    duration_ms: number;
    query_count: number;
    db_ms: number;
    memory_mb: number;
    status_code: number;
};

export type PerformancePage = {
    days: number;
    periods: number[];
    sort: string;
    sorts: Option[];
    route: string;
    stats: PerformanceStat[];
    slow: SlowRequestRow[];
    slow_pagination: Pagination;
    summary: {
        hits: number;
        slow_hits: number;
        avg_ms: number;
        slow_ms: number;
        enabled: boolean;
    };
    query: Query;
};

export type BackupsPage = {
    rows: {
        name: string;
        created_at: string;
        created_human: string;
        size: string;
        download_url: string;
        destroy_url: string;
    }[];
    keep_days: number;
    time: string;
    offsite: {
        ok: boolean | null;
        name: string | null;
        at: string | null;
        at_human: string | null;
        last_ok_at: string | null;
        error: string | null;
        keep_days: number;
    } | null;
    can: { create: boolean; delete: boolean };
    urls: { store: string };
};

export type UserRow = {
    id: number;
    name: string;
    username: string;
    email: string;
    initials: string;
    roles: string[];
    all_warehouses: boolean;
    warehouses: string[];
    all_shops: boolean;
    shops: string[];
    is_active: boolean;
    last_login_human: string | null;
    is_self: boolean;
    manageable: boolean;
    edit_url: string;
};

export type UsersPage = {
    query: Query;
    filtered: boolean;
    roles: Option[];
    rows: UserRow[];
    pagination: Pagination;
    can: MasterCan;
    urls: { create: string };
};

export type PermissionGroup = {
    key: string;
    label: string;
    icon: string;
    permissions: { name: string; label: string }[];
};

export type ShopOption = {
    key: string;
    platform: "shopee" | "tiktok";
    name: string;
    warehouse_id: number | null;
    warehouse: string | null;
    is_active: boolean;
};

export type UserForm = {
    record: {
        id: number | null;
        name: string | null;
        username: string | null;
        email: string | null;
        phone: string | null;
        is_active: boolean;
        roles: number[];
        permissions: string[];
        all_warehouses: boolean;
        warehouses: number[];
        all_shops: boolean;
        shops: string[];
    };
    is_self: boolean;
    roles: {
        id: number;
        name: string;
        is_super_admin: boolean;
        permissions: string[];
    }[];
    permission_groups: PermissionGroup[];
    warehouses: WarehouseOption[];
    can_grant_all_warehouses: boolean;
    shops: ShopOption[];
    can_grant_all_shops: boolean;
    urls: { back: string; submit: string };
};

export type RoleRow = {
    id: number;
    name: string;
    is_super_admin: boolean;
    permissions_count: number;
    users_count: number;
    edit_url: string;
    users_url: string;
};

export type RolesPage = {
    total_permissions: number;
    rows: RoleRow[];
    can: MasterCan & { users: boolean };
    urls: { create: string };
};

export type RoleForm = {
    record: { id: number | null; name: string | null; permissions: string[] };
    permission_groups: PermissionGroup[];
    urls: { back: string; submit: string };
};

export type AlertTone = "rose" | "amber" | "slate";

export type NotificationsSummary = {
    total: number;
    unread: number;
    groups: {
        key: string;
        label: string;
        hint: string;
        count: number;
        unread: number;
        icon: string;
        tone: AlertTone;
    }[];
    urls: { index: string };
};

export type NotificationItem = {
    key: string;
    unread: boolean;
    title: string;
    title_url: string | null;
    mono: boolean;
    subtitle: string | null;
    lines: {
        text: string;
        tone?: "rose" | "amber" | "emerald" | null;
        mono?: boolean;
    }[];
    right: {
        primary: string;
        primary_tone?: "rose" | "amber" | "muted" | null;
        secondary?: string | null;
        secondary_title?: string | null;
    } | null;
    action: { label: string; url: string; icon?: string } | null;
};

export type NotificationGroup = {
    key: string;
    label: string;
    hint: string;
    count: number;
    unread: number;
    icon: string;
    tone: AlertTone;
    actions: { label: string; url: string; primary: boolean }[];
    items: NotificationItem[];
    more: number;
};

export type NotificationsPage = {
    unread: number;
    total: number;
    groups: NotificationGroup[];
    urls: { reorder: string | null };
};

export type MobileAppPage = {
    app: {
        version_name: string;
        version_code: number;
        url: string;
        changelog: string | null;
    };
    qr: string | null;
    host: string;
    can: { releases: boolean };
    releases: {
        id: number;
        version_name: string;
        version_code: number;
        changelog: string | null;
        is_mandatory: boolean;
        is_latest: boolean;
        size: string;
        created_at: string;
        creator: string | null;
        source: string;
        download_url: string;
        edit_url: string;
    }[];
    urls: { create: string | null };
};

export type ReleaseForm = {
    record: {
        id: number | null;
        version_name: string | null;
        version_code: number | null;
        changelog: string | null;
        is_mandatory: boolean;
        size: string | null;
    };
    latest: { version_name: string; version_code: number } | null;
    github_template: string;
    max_upload_mb: number;
    urls: { back: string; submit: string };
};

/* ---------- Penjualan: Retur & Serah Terima (fase 5a) ---------- */

export type ReturnRow = {
    id: number;
    number: string;
    date: string;
    order: { number: string; url: string | null } | null;
    channel: string | null;
    sender: string;
    tracking: string | null;
    warehouse: string;
    received: number;
    good: number;
    damaged: number;
    missing: number;
    status: DocStatus;
    stage: number;
    is_draft: boolean;
    is_inspected: boolean;
    url: string;
    edit_url: string;
    inspect_url: string;
};

export type ReturnList = {
    query: Query;
    filtered: boolean;
    options: {
        statuses: Option[];
        sources: Option[];
        warehouses: WarehouseOption[];
    };
    rows: ReturnRow[];
    pagination: Pagination;
    urls: {
        create: string;
        create_manual: string;
        export: string;
        print: string;
        print_today: string;
    };
    can: { create: boolean; inspect: boolean; finalize: boolean };
    stages: { key: ReturnStage; label: string; hint: string }[];
    finalize_url: string;
};
/** Tahap retur: draft = Barang Datang, inspected = Sudah Dicek, received = Selesai (stok berubah). */
export type ReturnStage = "draft" | "inspected" | "received";

export type ReturnOrderLine = {
    id: number;
    product_variant_id: number;
    sku: string;
    barcode: string | null;
    label: string;
    bundle: string | null;
    shipped: number;
    returned: number;
    remaining: number;
};

export type ReturnOrder = {
    id: number;
    number: string;
    url: string;
    customer_name: string;
    channel_name: string | null;
    external_number: string | null;
    tracking_number: string | null;
    warehouse_id: number;
    shipped_at: string | null;
    returns: string[];
    items: ReturnOrderLine[];
};

export type ReturnLookup = { matched_tracking: boolean; orders: ReturnOrder[] };

export type ReturnItemInput = {
    sales_order_item_id: string;
    product_variant_id: string;
    qty_received: string | number;
    qty_good: string | number;
    qty_packaging_damaged: string | number;
    qty_damaged: string | number;
    qty_missing: string | number;
    warehouse_location_id: string;
    reason: string;
    photo_path: string;
    photo_url: string;
    notes: string;
};

export type ReturnForm = {
    locked: boolean;
    message?: string;
    redirect?: string;
    /** arrival = tahap 1 (jumlah datang), inspection = tahap 2 (kondisi per barang). */
    stage: "arrival" | "inspection";
    record: {
        id: number | null;
        status: ReturnStage;
        number: string | null;
        source: "order" | "manual";
        warehouse_id: number | null;
        return_date: string;
        tracking_number: string | null;
        sender_name: string | null;
        sender_phone: string | null;
        channel_name: string | null;
        external_number: string | null;
        notes: string | null;
        items: ReturnItemInput[];
    };
    order: ReturnOrder | null;
    options: {
        warehouses: { id: number; label: string }[];
        reasons: Option[];
        locations: LocationOption[];
        variants: VariantOption[];
        /** Lokasi tetap SKU per gudang: [[gudang, varian, [[lokasi, sisaRuang|null], ...]], ...] (lihat lib/fixed-bins). */
        defaults: [number, number, [number, number | null][]][];
        today: string;
        number_example: string;
    };
    can: { inspect: boolean; finalize: boolean };
    urls: { back: string; inspect: string | null };
};

export type ReturnDetail = {
    return: {
        id: number;
        number: string;
        status: DocStatus;
        stage: number;
        is_draft: boolean;
        is_inspected: boolean;
        is_final: boolean;
        date: string;
        source: "order" | "manual";
        sender: string;
        sender_phone: string | null;
        tracking: string | null;
        channel: string;
        order: { number: string; url: string | null } | null;
        marketplace_status: string | null;
        warehouse: { id: number; code: string; name: string };
        notes: string | null;
        movement: { number: string; url: string | null } | null;
        damaged_url: string | null;
        creator: string | null;
        created_at: string;
        inspector: string | null;
        inspected_at: string | null;
        receiver: string | null;
        received_at: string | null;
        totals: {
            received: number;
            good: number;
            packaging_damaged: number;
            damaged: number;
            missing: number;
        };
    };
    items: {
        no: number;
        photo_url: string | null;
        sku: string;
        product: string;
        name: string | null;
        unit: string | null;
        bundle: string | null;
        outside_order: boolean;
        received: number;
        good: number;
        packaging_damaged: number;
        damaged: number;
        missing: number;
        /** Kondisi sudah lengkap (jumlah cocok & alasan terisi). */
        checked: boolean;
        location: string | null;
        reason: string | null;
        notes: string | null;
    }[];
    can: {
        edit: boolean;
        delete: boolean;
        inspect: boolean;
        finalize: boolean;
    };
    stages: { key: ReturnStage; label: string; hint: string }[];
    urls: { list: string; edit: string; inspect: string; finalize: string };
    history: ActivityHistoryData;
};

export type HandoverOrderRow = {
    id: number;
    code: string;
    number: string;
    customer: string;
    courier: string | null;
    time: string | null;
    url: string | null;
};

export type HandoverList = {
    query: Query;
    today_count: number;
    ready: { courier: string; count: number }[];
    recent: HandoverOrderRow[];
    rows: {
        id: number;
        number: string;
        date: string;
        warehouse: string;
        courier: string;
        orders_count: number;
        is_open: boolean;
        url: string;
        manifest_url: string;
    }[];
    pagination: Pagination;
    statuses: Option[];
};

export type HandoverDetail = {
    handover: {
        id: number;
        number: string;
        date: string;
        warehouse: string;
        courier: string;
        is_open: boolean;
        last_scan: string | null;
        creator: string | null;
        orders_count: number;
        signed: {
            receiver: string | null;
            at: string;
            signature_url: string | null;
        } | null;
    };
    orders: HandoverOrderRow[];
    urls: { list: string; manifest: string };
};

/* ---------- Pesanan: form buat / edit, picking, atur pengiriman (fase 5b) ---------- */

/** Satu baris form pesanan: ref gabungan v:<id varian> atau b:<id paket>. */
export type OrderItemInput = {
    ref: string;
    qty: string | number;
    price: string | number;
    notes: string;
};

export type OrderFormVariant = {
    ref: string;
    sku: string;
    barcode: string | null;
    aliases: string[];
    label: string;
    price: number | null;
};

export type OrderForm = {
    locked: boolean;
    message?: string;
    redirect?: string;
    record: {
        id: number | null;
        number: string | null;
        kind: "sale" | "outbound";
        outbound_purpose: string | null;
        warehouse_id: number | null;
        order_date: string | null;
        channel_name: string | null;
        external_number: string | null;
        customer_name: string | null;
        customer_phone: string | null;
        delivery_type: string;
        shipping_address: string | null;
        courier_id: number | null;
        courier_service: string | null;
        shipping_fee: number | string;
        discount: number | string;
        payment_method: string | null;
        payment_status: string | null;
        notes: string | null;
        items: OrderItemInput[];
    };
    number_example: string;
    today: string;
    can_confirm: boolean;
    options: {
        warehouses: { id: number; label: string }[];
        couriers: { id: number; name: string }[];
        channels: string[];
        variants: OrderFormVariant[];
        outbound_purposes: Option[];
        delivery_types: {
            value: string;
            label: string;
            description: string;
            icon: string;
        }[];
        payment_methods: Option[];
        payment_statuses: Option[];
    };
    urls: {
        save: string;
        back: string;
        list: string;
        create_sale: string;
        create_outbound: string;
    };
};

export type PickingRow = {
    warehouse_location_id: string;
    qty: string | number;
};

export type PickingItem = {
    id: number;
    sku: string;
    name: string;
    bundle_sku: string | null;
    qty: number;
    unit: string;
    unbinned: number;
    rows: PickingRow[];
    options: { value: string; text: string }[];
};

export type PickingData = {
    blocked: boolean;
    message?: string;
    redirect?: string;
    order: { id: number; number: string; warehouse: string; url: string };
    shortage: { sku: string; needed: number; free: number; short: number }[];
    items: PickingItem[];
    urls: { pick: string; pick_list: string; transfers: string | null };
};

export type ShipmentMethod = {
    value: string;
    label: string;
    description: string;
    icon: string;
};

export type ShipmentForm = {
    blocked: boolean;
    message?: string;
    redirect?: string;
    order: {
        id: number;
        number: string;
        platform: "shopee" | "tiktok" | null;
        platform_name: string;
        customer_name: string;
        customer_phone: string | null;
        shipping_address: string | null;
        courier: string | null;
        ship_by: { label: string; urgent: boolean } | null;
        url: string;
    };
    record: {
        shipping_method: string | null;
        pickup_at: string;
        pickup_address: string;
        dropoff_point: string | null;
        courier_id: number | null;
        courier_service: string | null;
        tracking_number: string | null;
        sender_real_name: string | null;
    };
    error: string | null;
    methods: ShipmentMethod[];
    default_method: string | null;
    shopee: {
        pickup: {
            needs: string[];
            addresses: {
                address_id: string;
                label: string;
                flags: string[];
                slots: {
                    pickup_time_id: string;
                    label: string;
                    recommended: boolean;
                }[];
            }[];
        } | null;
        dropoff: {
            needs: string[];
            branches: Option[];
            slugs: Option[];
        } | null;
        non_integrated: boolean;
    } | null;
    tiktok: {
        pickup: { slots: Option[] } | null;
        dropoff: { url: string | null } | null;
    } | null;
    raw: unknown;
    couriers: { id: number; name: string }[];
    urls: { save: string; self: string };
};

// ---- Barcode alias & barcode tidak dikenali (fase 5c) ----------------------

export type BarcodeAliasRow = {
    id: number;
    barcode: string;
    sku: string | null;
    name: string | null;
    primary_barcode: string | null;
    notes: string | null;
    created_at: string | null;
    creator: string | null;
};
export type BarcodeAliasList = {
    query: Query;
    filtered: boolean;
    open_misses: number;
    rows: BarcodeAliasRow[];
    pagination: Pagination;
    can: { edit: boolean };
    urls: { export: string; import: string; lookup: string; misses: string };
};

export type BarcodeMissRow = {
    id: number;
    code: string;
    context: string;
    scan_count: number;
    last_seen_at: string | null;
    user: string | null;
    warehouse: string | null;
    order: { number: string; url: string | null } | null;
    resolved: boolean;
    resolution: {
        label: string;
        by: string | null;
        at: string;
        note: string | null;
    } | null;
};
export type BarcodeMissList = {
    query: Query;
    status: "open" | "resolved" | "all";
    filtered: boolean;
    open_misses: number;
    options: { statuses: Option[]; contexts: Option[]; resolutions: Option[] };
    rows: BarcodeMissRow[];
    pagination: Pagination;
    can: { edit: boolean };
    urls: { export: string; lookup: string; aliases: string };
};

// ---- Isi zona / rak / bin (tujuan QR label) --------------------------------

export type MovingClassKey = "fast" | "medium" | "slow" | "dead";
export type MovingClass = {
    key: MovingClassKey;
    label: string;
    short: string;
    color: "emerald" | "sky" | "amber" | "slate";
};
export type AdviceTone = "emerald" | "sky" | "amber" | "rose" | "slate";

export type AreaSummary = {
    skus: number;
    qty: number;
    bins: number;
    filled: number;
    empty: number;
    restock: number;
    attention: number;
    missing: number;
    classes: Record<MovingClassKey, number>;
    area: string | null;
    lookback: number;
};

export type AreaSkuRow = {
    id: number;
    sku: string;
    product_name: string;
    variant_name: string | null;
    unit: string | null;
    qty: number;
    bins: {
        id: number;
        code: string;
        qty: number;
        fixed: boolean;
        url: string;
    }[];
    class: MovingClassKey | null;
    sold: number;
    available: number;
    min_stock: number | null;
    below_min: boolean;
    days_left: number | null;
    advice: { tone: AdviceTone; text: string }[];
};

export type AreaMissingRow = {
    id: number;
    sku: string;
    name: string;
    unit: string | null;
    bins: string[];
    available: number;
    class: MovingClassKey | null;
};

export type AreaWarehouse = { id: number; code: string; name: string };

type AreaBase = {
    summary: AreaSummary;
    classes: MovingClass[];
    skus: AreaSkuRow[];
    missing: AreaMissingRow[];
};

export type AreaZone = AreaBase & {
    zone: {
        id: number;
        code: string;
        name: string | null;
        type: string;
        moving_area: string | null;
        is_active: boolean;
        racks_count: number;
        warehouse: AreaWarehouse;
    };
    racks: {
        id: number;
        code: string;
        name: string | null;
        levels: number;
        is_active: boolean;
        bins: number;
        filled: number;
        qty: number;
        skus: number;
        url: string;
        label_url: string | null;
    }[];
    urls: { zones: string | null; labels: string | null; edit: string | null };
};

export type AreaBinCard = {
    id: number;
    code: string;
    level: number | null;
    position: number | null;
    active: boolean;
    max_qty: number | null;
    qty: number;
    url: string;
    items: {
        id: number;
        sku: string;
        name: string;
        qty: number;
        class: MovingClassKey | null;
    }[];
};

export type AreaRack = AreaBase & {
    rack: {
        id: number;
        code: string;
        name: string | null;
        levels: number;
        bins_count: number;
        is_active: boolean;
    };
    zone: {
        id: number;
        code: string;
        name: string | null;
        moving_area: string | null;
        url: string;
        warehouse: AreaWarehouse;
    };
    bins: AreaBinCard[];
    urls: { labels: string | null; edit: string | null };
};

export type AreaBinChoice = { warehouse: string; path: string; url: string };

export type AreaBin = AreaBase & {
    code: string;
    choose: null;
    bin: {
        id: number;
        code: string;
        level: number | null;
        position: number | null;
        type: string;
        max_qty: number | null;
        is_active: boolean;
        warehouse: AreaWarehouse;
        zone: { id: number; code: string; url: string } | null;
        rack: { id: number; code: string; url: string } | null;
    };
    recent: {
        moves: number;
        in: number;
        out: number;
        last_at: string | null;
        last_at_human: string | null;
    };
    ledger: {
        rows: {
            id: number;
            date: string;
            type: MovementType;
            counterpart: string | null;
            sku: string | null;
            name: string | null;
            qty_in: number;
            qty_out: number;
            movement: {
                number: string | null;
                reference: string | null;
                url: string | null;
            };
        }[];
        pagination: Pagination;
    };
    urls: { labels: string | null; edit: string | null };
};

export type AreaBinResponse =
    AreaBin | { code: string; choose: AreaBinChoice[] };

// ---- Permintaan Barang antar gudang (PB) ----
export type StockRequestRow = {
    id: number;
    number: string;
    date: string;
    needed_by: string | null;
    overdue: boolean;
    from: { id: number; code: string | null; name: string | null };
    to: { id: number; code: string | null; name: string | null };
    requested: number;
    sent: number;
    received: number;
    /** Pcs di transfer Dalam Perjalanan untuk PB ini (dikirim, belum sampai). */
    in_transit: number;
    items: DocItemsSummary;
    remaining: number;
    status: DocStatus;
    can_send: boolean;
    creator: string | null;
    url: string;
};
export type StockRequestList = {
    query: Query;
    filtered: boolean;
    counts: Record<string, number>;
    options: {
        statuses: Option[];
        warehouses: WarehouseOption[];
        suppliers: WarehouseOption[];
        due: Option[];
        creators: { id: number; name: string }[];
    };
    rows: StockRequestRow[];
    pagination: Pagination;
    urls: { create: string; send: string };
    can: { create: boolean };
};
/** Tampilan Permintaan Barang per SKU untuk gudang pemasok (/inventori/permintaan/per-sku). */
export type StockRequestSkuRoute = {
    from: { id: number; code: string; name: string };
    to: { id: number; code: string; name: string };
    requests: number;
    /** PB terbuka di rute ini yang sudah lewat tanggal kebutuhan. */
    overdue?: number;
    remaining?: number;
    can_send: boolean;
};
export type StockRequestSkuRow = {
    variant_id: number;
    sku: string;
    product: string;
    name: string | null;
    unit: string | null;
    per: number | null;
    requested: number;
    sent: number;
    remaining: number;
    remaining_label: string | null;
    /** Stok tersedia (stok fisik dikurangi pesanan yang menahan) di gudang pemasok. */
    available: number;
    short: number;
    /** PB penyumbang, urut alokasi otomatis saat dikirim. */
    requests: {
        id: number;
        number: string;
        remaining: number;
        needed_by: string | null;
        overdue: boolean;
        url: string;
    }[];
};
export type StockRequestSkuList = {
    query: Query;
    routes: StockRequestSkuRoute[];
    route: StockRequestSkuRoute | null;
    route_invalid: boolean;
    rows: StockRequestSkuRow[];
    urls: { list: string; send: string };
    can: { create: boolean };
};
export type StockRequestItemInput = {
    product_variant_id: string;
    qty_requested: string | number;
    notes: string;
};
export type StockRequestForm = {
    locked: boolean;
    redirect?: string;
    record: {
        id: number | null;
        number: string | null;
        to_warehouse_id: number | null;
        from_warehouse_id: number | null;
        request_date: string;
        needed_by: string | null;
        reference: string | null;
        notes: string | null;
        items: StockRequestItemInput[];
    };
    options: {
        requesters: { id: number; label: string }[];
        suppliers: { id: number; label: string }[];
        /** Gudang cadangan tiap gudang peminta (bawaan gudang pemasok). */
        supply_of: Record<string, number>;
        variants: VariantOption[];
        today: string;
    };
    urls: { back: string };
};
/** Info stok per SKU untuk baris form PB (GET /api/inventory/requests/stock). */
export type StockRequestStockInfo = {
    on_hand: number;
    available: number;
    supplier_available: number;
    transit: number;
    min: number | null;
    max: number | null;
};
/** Saran isi ulang gudang peminta untuk form PB (GET /api/inventory/requests/suggest). */
export type StockRequestSuggestion = {
    supply: { id: number; code: string } | null;
    rows: {
        variant_id: number;
        sku: string;
        name: string;
        qty: number;
        qty_label: string | null;
        available: number;
        transit: number;
        min: number | null;
        max: number | null;
        source_free: number;
        urgent: boolean;
    }[];
};
export type StockRequestDetail = {
    request: {
        id: number;
        number: string;
        status: DocStatus;
        is_open: boolean;
        from: { id: number; code: string; name: string };
        to: { id: number; code: string; name: string };
        date: string;
        needed_by: string | null;
        overdue: boolean;
        reference: string | null;
        notes: string | null;
        creator: string | null;
        created_at: string;
        completed_at: string | null;
        closed_at: string | null;
        closer: string | null;
        close_reason: string | null;
        totals: {
            requested: number;
            sent: number;
            received: number;
            /** Pcs di transfer Dalam Perjalanan (dikirim, belum sampai). */
            in_transit: number;
            remaining: number;
        };
    };
    items: {
        id: number;
        sku: string;
        product: string;
        name: string | null;
        unit: string | null;
        notes: string | null;
        requested: number;
        requested_label: string | null;
        sent: number;
        received: number;
        in_transit: number;
        remaining: number;
    }[];
    shipments: {
        id: number;
        number: string;
        date: string;
        status: DocStatus;
        qty: number;
        received_qty: number | null;
        creator: string | null;
        received_at: string | null;
        url: string;
        delivery_note_url: string;
    }[];
    can: { send: boolean; edit: boolean; close: boolean; reopen: boolean };
    urls: { list: string; edit: string; send: string; transfers: string };
    history: ActivityHistoryData;
};

/** Halaman Cek Resi Pending (/pesanan/resi-pending): resi terbit sebelum hari ini yang belum beres. */
export type PendingTrackingRow = {
    id: number;
    number: string;
    url: string;
    status: string;
    status_label: string;
    customer: string;
    channel: string;
    platform: "shopee" | "tiktok" | null;
    marketplace_status: string | null;
    warehouse: string | null;
    courier: string | null;
    speed: string | null;
    tracking_number: string | null;
    label_printed: boolean;
    since: string | null;
    since_label: string | null;
    days: number | null;
};

export type PendingTracking = {
    query: Query;
    before: string;
    sections: {
        not_handed: { total: number; orders: PendingTrackingRow[] };
        not_scanned: { total: number; orders: PendingTrackingRow[] };
    };
    warehouses: { id: number; code: string; name: string }[];
    urls: { orders: string; handovers: string; awaiting_courier_list: string };
};
