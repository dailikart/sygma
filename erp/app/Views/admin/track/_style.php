<style>
.trk-line { position: relative; }
.trk-stop { display: flex; gap: .75rem; align-items: flex-start; position: relative; padding: .35rem 0; }
.trk-pin { flex: 0 0 auto; width: 30px; height: 30px; border-radius: 50%; background: var(--brand); color: #fff; font-weight: 700; display: flex; align-items: center; justify-content: center; box-shadow: 0 0 0 3px #fff, 0 0 0 4px rgba(0,0,0,.12); }
.trk-start .trk-pin { background: #16a34a; } .trk-end .trk-pin { background: #dc2626; } .trk-now .trk-pin, .trk-here .trk-pin { background: #0ea5e9; }
.trk-leg { margin-left: 14px; border-left: 3px dashed #cbd5e1; padding: .5rem 0 .5rem 1.4rem; font-size: .9rem; }
.trk-leg .bi { color: var(--brand); }
.trk-big { font-size: 1.15rem; padding: .9rem 1rem; border-radius: 14px; font-weight: 600; }
.trk-km { font-size: 2rem; font-weight: 700; line-height: 1; }
.trk-pinicon { width: 26px; height: 26px; border-radius: 50%; color: #fff; font-weight: 700; display: flex; align-items: center; justify-content: center; border: 2px solid #fff; box-shadow: 0 1px 4px rgba(0,0,0,.4); font-size: 13px; }
#tmap { height: 380px; border-radius: 12px; }
@media (max-width: 767.98px) { #tmap { height: 280px; } }
</style>
