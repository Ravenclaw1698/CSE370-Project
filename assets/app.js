/* ==========================================================================
   NGO Microfinance & Skill-Based Employment Portal — UI Interactions
   Theme toggle, mobile sidebar, status pill hydration, password controls
   ========================================================================== */

(function () {
  // 1. Light / Dark theme toggle (persisted in localStorage)
  const root = document.documentElement;
  const saved = localStorage.getItem("portal_theme");
  if (saved === "dark" || saved === "light") {
    root.setAttribute("data-theme", saved);
  }

  function updateThemeIcons() {
    const isDark = root.getAttribute("data-theme") === "dark";
    document.querySelectorAll("[data-theme-toggle]").forEach((btn) => {
      btn.setAttribute("aria-label", isDark ? "Switch to light mode" : "Switch to dark mode");
      btn.setAttribute("title", isDark ? "Switch to light mode" : "Switch to dark mode");
      const label = btn.querySelector("[data-theme-label]");
      if (label) label.textContent = isDark ? "Light" : "Dark";
    });
  }

  document.addEventListener("DOMContentLoaded", () => {
    updateThemeIcons();

    document.querySelectorAll("[data-theme-toggle]").forEach((btn) => {
      btn.addEventListener("click", () => {
        const next = root.getAttribute("data-theme") === "dark" ? "light" : "dark";
        root.setAttribute("data-theme", next);
        localStorage.setItem("portal_theme", next);
        updateThemeIcons();
      });
    });

    // 2. Mobile workspace sidebar drawer
    const sidebar = document.getElementById("app-sidebar");
    const backdrop = document.getElementById("sidebar-backdrop");
    const menuBtn = document.getElementById("mobile-menu-btn");

    if (sidebar && backdrop && menuBtn) {
      const closeMenu = () => {
        sidebar.classList.remove("open");
        backdrop.classList.remove("open");
      };
      menuBtn.addEventListener("click", () => {
        sidebar.classList.toggle("open");
        backdrop.classList.toggle("open");
      });
      backdrop.addEventListener("click", closeMenu);
    }

    // 3. Auto-wrap raw tables in scrollable .table-wrap for clean rounded borders
    document.querySelectorAll(".workspace-body table, .landing-container table").forEach((tbl) => {
      if (!tbl.parentElement.classList.contains("table-wrap")) {
        const wrap = document.createElement("div");
        wrap.className = "table-wrap";
        tbl.parentNode.insertBefore(wrap, tbl);
        wrap.appendChild(tbl);
      }
    });

    // 4. Auto-hydrate status pills across all teammate pages (Lagno, Jim, Shishir)
    const statusMap = {
      verified: "badge-success",
      paid: "badge-success",
      hired: "badge-success",
      completed: "badge-success",
      open: "badge-success",
      active: "badge-success",
      approved: "badge-success",
      disbursed: "badge-accent",
      pending: "badge-warning",
      partial: "badge-warning",
      shortlisted: "badge-warning",
      interviewed: "badge-accent",
      applied: "badge-neutral",
      rejected: "badge-error",
      overdue: "badge-error",
      closed: "badge-error",
      defaulted: "badge-error",
      suspended: "badge-error",
      inactive: "badge-neutral"
    };

    document.querySelectorAll("table td b, table td strong, [data-status-pill]").forEach((el) => {
      if (el.classList.contains("badge")) return;
      const key = el.textContent.trim().toLowerCase();
      if (statusMap[key]) {
        el.classList.add("badge", statusMap[key]);
      }
    });

    // 5. Show/Hide Password Eye Button + Caps Lock indicator
    document.querySelectorAll("[data-pw-toggle]").forEach((btn) => {
      const targetId = btn.getAttribute("data-pw-toggle");
      const input = document.getElementById(targetId);
      if (!input) return;

      btn.addEventListener("click", () => {
        const showing = input.type === "text";
        input.type = showing ? "password" : "text";
        btn.setAttribute("aria-pressed", String(!showing));
        btn.setAttribute("aria-label", showing ? "Show password" : "Hide password");
        const eyeOpen = btn.querySelector("[data-eye-open]");
        const eyeClosed = btn.querySelector("[data-eye-closed]");
        if (eyeOpen && eyeClosed) {
          eyeOpen.style.display = showing ? "block" : "none";
          eyeClosed.style.display = showing ? "none" : "block";
        }
      });

      const capsHint = document.querySelector(`[data-caps-for="${targetId}"]`);
      if (capsHint) {
        const checkCaps = (e) => {
          const on = e.getModifierState && e.getModifierState("CapsLock");
          capsHint.style.display = on ? "flex" : "none";
        };
        input.addEventListener("keydown", checkCaps);
        input.addEventListener("keyup", checkCaps);
        input.addEventListener("blur", () => (capsHint.style.display = "none"));
      }
    });

    // 6. Live Password Strength Meter (on Register page)
    const regPw = document.getElementById("reg-password");
    const pwMeter = document.getElementById("pw-meter");
    if (regPw && pwMeter) {
      const rules = [
        { id: "r-len", test: (v) => v.length >= 6 },
        { id: "r-case", test: (v) => /[a-z]/.test(v) && /[A-Z]/.test(v) },
        { id: "r-num", test: (v) => /\d/.test(v) },
        { id: "r-sym", test: (v) => /[^A-Za-z0-9]/.test(v) }
      ];
      const tiers = [
        { label: "", color: "transparent" },
        { label: "Weak", color: "var(--error)" },
        { label: "Fair", color: "var(--warning)" },
        { label: "Good", color: "var(--accent)" },
        { label: "Strong", color: "var(--success)" }
      ];
      const bars = pwMeter.querySelectorAll(".pw-bar span");
      const labelEl = document.getElementById("pw-strength-label");

      const updateMeter = () => {
        const v = regPw.value;
        let score = 0;
        rules.forEach((r) => {
          const ok = r.test(v);
          if (ok) score++;
          const li = document.getElementById(r.id);
          if (li) li.classList.toggle("ok", ok);
        });
        const tier = v ? tiers[Math.max(1, score)] : tiers[0];
        bars.forEach((bar, i) => {
          bar.style.width = v && i < score ? "100%" : "0%";
          bar.style.background = tier.color;
        });
        if (labelEl) labelEl.textContent = tier.label;
      };

      regPw.addEventListener("input", updateMeter);
      regPw.addEventListener("focus", () => (pwMeter.style.display = "block"));
    }

    // 7. Interactive Bento Showcase Tabs (Landing Page)
    const bentoBtns = document.querySelectorAll("[data-bento-tab]");
    const bentoPanels = document.querySelectorAll("[data-bento-panel]");
    if (bentoBtns.length && bentoPanels.length) {
      bentoBtns.forEach((btn) => {
        btn.addEventListener("click", () => {
          const target = btn.getAttribute("data-bento-tab");
          bentoBtns.forEach((b) => {
            const active = b === btn;
            b.classList.toggle("active", active);
            b.setAttribute("aria-selected", String(active));
          });
          bentoPanels.forEach((p) => {
            p.classList.toggle("active", p.getAttribute("data-bento-panel") === target);
          });
        });
      });
    }

    // 8. Demo Quick-Fill chips on Login page
    document.querySelectorAll("[data-demo-email]").forEach((btn) => {
      btn.addEventListener("click", () => {
        const emailInput = document.getElementById("login-email");
        const pwInput = document.getElementById("login-password");
        if (emailInput) emailInput.value = btn.getAttribute("data-demo-email");
        if (pwInput) pwInput.value = "password";
        if (emailInput) emailInput.focus();
      });
    });
  });
})();
