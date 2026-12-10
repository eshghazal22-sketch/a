-- =============================================================
--  ساختار پایگاه داده برای کنتور حرفه‌ای وبلاگ
--  این فایل را در SQL Editor سرویس Supabase اجرا (Run) کنید.
-- =============================================================

-- فعال‌سازی افزونه تولید UUID
create extension if not exists pgcrypto;

-- ----------------------------------------------------------------
--  جدول وبلاگ‌های ثبت‌شده
-- ----------------------------------------------------------------
create table if not exists blogs (
  id            uuid primary key default gen_random_uuid(),
  blog_url      text not null,
  password_hash text not null,          -- هش SHA-256 رمز ورود
  created_at    timestamptz not null default now()
);

create index if not exists idx_blogs_url on blogs(blog_url);

-- ----------------------------------------------------------------
--  جدول بازدیدها (هر بار لود شدن کنتور = یک رکورد)
-- ----------------------------------------------------------------
create table if not exists visits (
  id           uuid primary key default gen_random_uuid(),
  blog_id      uuid not null references blogs(id) on delete cascade,
  ip_address   text,
  country      text,
  country_code text,
  user_agent   text,
  visited_at   timestamptz not null default now()
);

create index if not exists idx_visits_blog_time on visits(blog_id, visited_at desc);
create index if not exists idx_visits_blog_ip   on visits(blog_id, ip_address);

-- ----------------------------------------------------------------
--  تابع محاسبه آمار (به‌صورت یک فراخوانی RPC)
--  محدوده «امروز» و «دیروز» از سمت کلاینت بر اساس ساعت محلی
--  بازدیدکننده ارسال می‌شود تا با روز محل کاربر مطابقت داشته باشد.
-- ----------------------------------------------------------------
create or replace function get_blog_stats(
  p_blog_id         uuid,
  p_today_start     timestamptz,
  p_today_end       timestamptz,
  p_yesterday_start timestamptz,
  p_yesterday_end   timestamptz
)
returns json as $$
declare
  result json;
begin
  select json_build_object(
    'today_views',
      (select count(*) from visits
         where blog_id = p_blog_id
           and visited_at >= p_today_start
           and visited_at <  p_today_end),
    'today_visitors',
      (select count(distinct ip_address) from visits
         where blog_id = p_blog_id
           and visited_at >= p_today_start
           and visited_at <  p_today_end
           and ip_address is not null),
    'yesterday_visitors',
      (select count(distinct ip_address) from visits
         where blog_id = p_blog_id
           and visited_at >= p_yesterday_start
           and visited_at <  p_yesterday_end
           and ip_address is not null),
    'total_visitors',
      (select count(distinct ip_address) from visits
         where blog_id = p_blog_id
           and ip_address is not null)
  ) into result;
  return result;
end;
$$ language plpgsql security definer;

-- ----------------------------------------------------------------
--  Row Level Security
--  برنامه کاملاً سمت‌کلاینت است؛ سیاست‌ها اجازه ثبت و خواندن
--  برای کلاینت ناشناس (anon) را می‌دهند تا کنتور کار کند.
--  امنیت صفحه جزئیات از طریق بررسی رمز ورود (هش‌شده) در
--  سمت کلاینت تأمین می‌شود.
-- ----------------------------------------------------------------
alter table blogs   enable row level security;
alter table visits  enable row level security;

drop policy if exists "blogs_insert_all"  on blogs;
drop policy if exists "blogs_select_all"  on blogs;
drop policy if exists "blogs_update_all"  on blogs;
drop policy if exists "visits_insert_all" on visits;
drop policy if exists "visits_select_all" on visits;

create policy "blogs_insert_all"  on blogs  for insert to anon, authenticated with check (true);
create policy "blogs_select_all"  on blogs  for select to anon, authenticated using (true);
create policy "blogs_update_all"  on blogs  for update to anon, authenticated using (true) with check (true);
create policy "visits_insert_all" on visits for insert to anon, authenticated with check (true);
create policy "visits_select_all" on visits for select to anon, authenticated using (true);
