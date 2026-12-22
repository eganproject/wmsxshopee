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
  settings_menu: { heading: string; items: { label: string; description: string; route: string; url: string; icon: string }[] }[];
  warehouses: Warehouse[];
  links: { profile: string; settings: string; notifications: string; logout: string };
};

export type Warehouse = { id: number; code: string; name: string; is_active: boolean };

export type Tone = "sky" | "emerald" | "violet" | "rose" | "slate";

export type Dashboard = {
  date: string;
  user_name: string;
  warehouse_id: number | null;
  warehouses: Warehouse[];
  cards: { key: string; label: string; value: number; hint: string; icon: string; tone: Tone; url: string | null }[];
  orders: {
    url: string;
    statuses: { status: string; label: string; hint: string | null; total: number; url: string }[];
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
    days: { date: string; label: string; today: boolean; in: number; out: number }[];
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

export type OrderLine = { sku: string; name: string; qty: number | null; tag: "paket" | "unmapped" | null };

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
  shipment: { kind: string; label: string; tone: "slate" | "sky" | "amber"; title: string | null; when: string | null } | null;
  courier: { name: string | null; service: string | null; speed: string | null; tracking_number: string | null } | null;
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
    note: { tone: "rose" | "emerald" | "amber"; text: string; title: string | null } | null;
    auto_shipped: boolean;
    qc: "unchecked" | "checked" | null;
  } | null;
  bulk: { arrange: boolean; arranged: boolean; manual: boolean; label: boolean; reprint: boolean; pick: boolean; picklist: boolean; qc: boolean };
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
  tabs: { key: string; label: string; hint: string; next: string | null; total: number }[];
  marketplace: {
    total: number;
    statuses: { key: string; label: string; hint: string; total: number; urgent: boolean }[];
    out_of_sync: number;
    legacy_shopee: string | null;
  };
  qc: { filter: "skipped" | "unchecked" | "checked" | null; count: number; banner: boolean };
  cancel_requests: {
    total: number;
    packed: number;
    items: { id: number; number: string; status: string; status_label: string; platform: "shopee" | "tiktok" | null; warehouse: string | null; url: string }[];
    show_all: boolean;
  };
  chips: {
    kinds: Option[];
    purposes: Option[] | null;
    platforms: Option[];
    shops: { name: string; platform: "shopee" | "tiktok" | null }[];
    couriers: { value: string; name: string; count: number }[];
    expeditions: { value: string; label: string; hint: string; count: number }[];
  };
  saved_filters: { id: number; name: string; query: Query; active: boolean; delete_url: string }[];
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
  pagination: { total: number; per_page: number; current_page: number; last_page: number; from: number | null; to: number | null };
  can: { create: boolean; fulfill: boolean; confirm: boolean; skip_scan: boolean };
  urls: {
    blade: string;
    export: string;
    import: string;
    create: string;
    bulk_pick: string;
    bulk_shipment: string;
    bulk_qc_check: string;
    labels: string;
    pick_list_bulk: string;
    saved_filter_store: string;
  };
};

export type ActionResult = { type: "success" | "info" | "error"; message: string; failures: Record<string, string> };

export type OrderHistory = {
  order: { number: string; channel: string; external_number: string | null; url: string; synced_at: string | null };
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
