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
