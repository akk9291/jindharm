@push('styles')
<style>
    .tr-eyebrow { font-size: 14px; font-weight: 700; color: #9A3412; letter-spacing: .06em; }
    .tr-h1 { font-family: var(--jd-serif); font-size: clamp(28px, 4vw, 40px); line-height: 1.25; margin: 4px 0 8px; color: #1C1917; }
    .tr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; }
    .tr-card { border: 1px solid #E7E5E4; border-radius: 16px; overflow: hidden; display: flex; flex-direction: column; background: #fff; transition: border-color .2s, box-shadow .2s, transform .2s; }
    .tr-card:hover { border-color: #FDBA74; box-shadow: 0 10px 24px rgba(124,45,18,.08); transform: translateY(-2px); }
    .tr-card-img { position: relative; display: block; height: 170px; background: #FFEDD5; }
    .tr-card-img img { width: 100%; height: 100%; object-fit: cover; }
    .tr-badge { display: inline-flex; align-items: center; font-size: 12.5px; font-weight: 700; padding: 4px 12px; border-radius: 999px; background: #FFEDD5; color: #9A3412; }
    .tr-card-img .tr-badge { position: absolute; top: 12px; left: 12px; background: #431407; color: #fff; }
    .tr-card-body { padding: 18px 20px 20px; display: flex; flex-direction: column; gap: 8px; flex: 1; }
    .tr-card-body h3 { font-size: 20px; line-height: 1.35; margin: 0; }
    .tr-card-body h3 a { color: #1C1917; text-decoration: none; }
    .tr-card-body h3 a:hover { color: #9A3412; }
    .tr-loc { font-size: 14px; font-weight: 600; color: #9A3412; }
    .tr-desc { margin: 0; font-size: 15.5px; color: #44403C; }
    .tr-line { display: flex; gap: 8px; align-items: flex-start; font-size: 15px; color: #44403C; }
    .tr-line i { color: #C2410C; width: 18px; text-align: center; margin-top: 4px; }
    .tr-actions { display: flex; gap: 8px; margin-top: auto; padding-top: 10px; }
    .tr-actions a { flex: 1; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; border-radius: 10px; font-weight: 600; font-size: 15px; text-decoration: none; }
    .tr-btn-primary { background: #C2410C; color: #fff !important; }
    .tr-btn-primary:hover { background: #9A3412; }
    .tr-btn-ghost { border: 1px solid #D6D3D1; color: #1C1917 !important; background: #fff; }
    .tr-btn-ghost:hover { border-color: #FDBA74; background: #FFF7ED; }
    .tr-filters { background: #FFF7ED; border: 1px solid #FED7AA; border-radius: 16px; padding: 16px; display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 14px; }
    .tr-filters .f { display: flex; flex-direction: column; gap: 4px; flex: 1 1 220px; min-width: 0; }
    .tr-filters label { font-size: 14px; font-weight: 600; color: #44403C; }
    .tr-types { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
    .tr-pill { min-height: 44px; display: inline-flex; align-items: center; padding: 0 18px; border-radius: 999px; border: 1px solid #D6D3D1; background: #fff; color: #1C1917 !important; font-weight: 600; text-decoration: none; }
    .tr-pill:hover { border-color: #FDBA74; background: #FFF7ED; }
    .tr-pill.on { background: #C2410C; border-color: #C2410C; color: #fff !important; }
    .tr-count { font-size: 15px; color: #57534E; margin-bottom: 16px; }
    .tr-empty { padding: 32px; border: 1px dashed #D6D3D1; border-radius: 16px; text-align: center; color: #57534E; }

    /* detail page */
    .tr-hero { display: flex; flex-wrap: wrap; gap: 32px; align-items: center; margin-bottom: 36px; }
    .tr-hero-text { flex: 1 1 440px; min-width: 0; display: flex; flex-direction: column; gap: 14px; }
    .tr-hero-media { flex: 1 1 380px; min-width: 0; }
    .tr-hero-media img { width: 100%; height: clamp(260px, 34vw, 400px); object-fit: cover; border-radius: 22px; border: 8px solid #fff; box-shadow: 0 20px 50px rgba(124,45,18,.18); }
    .tr-lead { font-size: 19px; line-height: 1.65; color: #44403C; margin: 0; }
    .tr-hero-actions { display: flex; flex-wrap: wrap; gap: 10px; }
    .tr-hero-actions a { min-height: 48px; padding: 0 22px; display: inline-flex; align-items: center; gap: 8px; border-radius: 12px; font-weight: 700; text-decoration: none; }
    .tr-btn-green { background: #15803D; color: #fff !important; }
    .tr-btn-green:hover { background: #166534; }
    .tr-section { margin-bottom: 36px; }
    .tr-section h2 { font-family: var(--jd-serif); font-size: clamp(22px, 3vw, 28px); margin: 0 0 16px; }
    .tr-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; margin: 0; }
    .tr-facts > div { border: 1px solid #E7E5E4; border-radius: 14px; padding: 14px 16px; background: #fff; }
    .tr-facts dt { font-size: 13px; font-weight: 600; color: #57534E; margin-bottom: 2px; }
    .tr-facts dd { margin: 0; font-size: 17px; font-weight: 700; color: #1C1917; }
    .tr-facts dd a { color: #9A3412; }
    .tr-map { width: 100%; height: clamp(280px, 42vw, 440px); border-radius: 18px; overflow: hidden; border: 1px solid #E7E5E4; background: #F5F5F4; }
    .tr-map iframe { width: 100%; height: 100%; border: 0; display: block; }
    .tr-help { padding: 16px 18px; border-radius: 14px; background: #FAFAF9; border: 1px solid #E7E5E4; font-size: 15px; color: #44403C; display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; justify-content: space-between; }
</style>
@endpush
