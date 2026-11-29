const menuToggle = document.querySelector(".menu-toggle");
const siteNav = document.querySelector(".site-nav");

let pageNavigationStarted = false;

function navigateWithTransition(destination) {
  if (pageNavigationStarted) return;
  pageNavigationStarted = true;
  document.body.classList.add("page-leaving");
  window.setTimeout(() => window.location.assign(destination), 180);
}

window.addEventListener("pageshow", () => {
  document.body.classList.remove("page-leaving");
  document.body.classList.add("page-entering");
  window.setTimeout(() => document.body.classList.remove("page-entering"), 600);
});

document.addEventListener("click", (event) => {
  if (
    event.defaultPrevented ||
    event.button !== 0 ||
    event.metaKey ||
    event.ctrlKey ||
    event.shiftKey ||
    event.altKey
  ) {
    return;
  }

  const target = event.target;
  const link = target instanceof Element ? target.closest("a[href]") : null;
  if (!link || link.target || link.hasAttribute("download")) return;

  const destination = new URL(link.href, window.location.href);
  if (
    destination.origin !== window.location.origin ||
    (destination.pathname === window.location.pathname &&
      destination.search === window.location.search)
  ) {
    return;
  }

  event.preventDefault();
  navigateWithTransition(destination.href);
});

function closeMenu() {
  if (!menuToggle || !siteNav) return;
  menuToggle.setAttribute("aria-expanded", "false");
  menuToggle.setAttribute("aria-label", "Открыть меню");
  siteNav.classList.remove("is-open");
  document.body.classList.remove("menu-open");
}

if (menuToggle && siteNav) {
  menuToggle.addEventListener("click", () => {
    const isExpanded = menuToggle.getAttribute("aria-expanded") === "true";
    menuToggle.setAttribute("aria-expanded", String(!isExpanded));
    menuToggle.setAttribute("aria-label", isExpanded ? "Открыть меню" : "Закрыть меню");
    siteNav.classList.toggle("is-open", !isExpanded);
    document.body.classList.toggle("menu-open", !isExpanded);
  });

  siteNav.addEventListener("click", (event) => {
    if (event.target.closest("a")) closeMenu();
  });
}

document.addEventListener("keydown", (event) => {
  if (event.key === "Escape") closeMenu();
});

const currentYear = document.querySelector("#current-year");
if (currentYear) currentYear.textContent = String(new Date().getFullYear());

const revealTargets = document.querySelectorAll(
  ".intro, .directions .section-heading, .direction-card, .club-gallery, .club-tour, .service-card, .trainer-card, .manifesto-inner, .membership-row, .faq-heading, .faq-list details, .contact-inner",
);

if (
  revealTargets.length &&
  "IntersectionObserver" in window
) {
  const revealObserver = new IntersectionObserver(
    (entries, observer) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add("is-visible");
          observer.unobserve(entry.target);
        }
      });
    },
    { rootMargin: "0px 0px -8% 0px", threshold: 0.12 },
  );

  revealTargets.forEach((target) => {
    target.classList.add("reveal");
    revealObserver.observe(target);
  });
}

document.querySelectorAll("[data-gallery-carousel]").forEach((carousel) => {
  const track = carousel.querySelector(".gallery-carousel-track");
  const viewport = carousel.querySelector(".gallery-carousel-window");
  const dotsContainer = carousel.querySelector(".gallery-carousel-dots");
  const count = carousel.querySelector(".gallery-carousel-count");
  const slides = Array.from(track.children);
  let activeIndex = 0;
  let pointerStartX = null;

  const dots = slides.map((slide, index) => {
    slide.setAttribute("aria-hidden", String(index !== activeIndex));
    slide.querySelector("img").draggable = false;

    const dot = document.createElement("button");
    dot.className = "gallery-carousel-dot";
    dot.type = "button";
    dot.setAttribute("aria-label", `Показать фото ${index + 1}`);
    dotsContainer.append(dot);
    dot.addEventListener("click", () => showSlide(index));
    return dot;
  });

  function showSlide(index) {
    activeIndex = (index + slides.length) % slides.length;
    track.style.transform = `translateX(-${activeIndex * 100}%)`;
    count.textContent = `${activeIndex + 1} / ${slides.length}`;

    slides.forEach((slide, slideIndex) => {
      slide.setAttribute("aria-hidden", String(slideIndex !== activeIndex));
    });

    dots.forEach((dot, dotIndex) => {
      if (dotIndex === activeIndex) {
        dot.setAttribute("aria-current", "true");
      } else {
        dot.removeAttribute("aria-current");
      }
    });
  }

  showSlide(0);

  carousel.querySelector(".gallery-carousel-prev").addEventListener("click", () => {
    showSlide(activeIndex - 1);
  });
  carousel.querySelector(".gallery-carousel-next").addEventListener("click", () => {
    showSlide(activeIndex + 1);
  });

  viewport.addEventListener("keydown", (event) => {
    if (event.key === "ArrowLeft" || event.key === "ArrowRight") {
      event.preventDefault();
      showSlide(activeIndex + (event.key === "ArrowRight" ? 1 : -1));
    }
  });

  viewport.addEventListener("pointerdown", (event) => {
    if (!event.target.closest("button")) pointerStartX = event.clientX;
  });
  viewport.addEventListener("pointerup", (event) => {
    if (pointerStartX === null) return;
    const distance = event.clientX - pointerStartX;
    pointerStartX = null;
    if (Math.abs(distance) > 45) showSlide(activeIndex + (distance < 0 ? 1 : -1));
  });
  viewport.addEventListener("pointercancel", () => {
    pointerStartX = null;
  });
});

const countrySelect = document.querySelector("#phone-country");
const phoneInput = document.querySelector("#phone");
const phonePrefix = document.querySelector("#phone-prefix");
const phoneHint = document.querySelector("#phone-hint");
const internationalPhone = document.querySelector("#phone-international");
const contactName = document.querySelector("#name");
const trainerSelection = document.querySelector(".trainer-selection");
const preferredTrainer = document.querySelector("#preferred-trainer");
const phoneFormMessage = document.querySelector(".form-message");
const selectedTrainer = new URLSearchParams(window.location.search).get("trainer");

if (selectedTrainer && preferredTrainer && trainerSelection) {
  preferredTrainer.value = selectedTrainer;
  trainerSelection.textContent = `Вы выбрали тренера: ${selectedTrainer}. Оставьте контакты — обсудим персональные занятия.`;
}

if (countrySelect && phoneInput && phonePrefix && phoneHint && internationalPhone) {
  function getPhoneCountry() {
    const option = countrySelect.selectedOptions[0];
    return {
      code: option.value,
      minimum: Number(option.dataset.min),
      maximum: Number(option.dataset.max),
      mask: option.dataset.mask,
    };
  }

  function updatePhone() {
    const country = getPhoneCountry();
    const rawValue = phoneInput.value;
    const startsWithInternationalPrefix = /^\s*(?:\+|00)/.test(rawValue);
    let digits = rawValue.replace(/\D/g, "");
    const codeDigits = country.code.replace(/\D/g, "");

    if (startsWithInternationalPrefix) {
      if (digits.startsWith("00")) digits = digits.slice(2);
      if (digits.startsWith(codeDigits)) {
        digits = digits.slice(codeDigits.length);
      } else {
        phoneInput.value = "";
        internationalPhone.value = "";
        phonePrefix.textContent = country.code;
        phoneHint.textContent = "Выберите страну по коду номера и введите номер ещё раз.";
        phoneHint.classList.add("is-error");
        phoneInput.setCustomValidity("Выберите страну, соответствующую коду телефона.");
        return;
      }
    } else if (
      country.code === "+7" &&
      digits.length === 11 &&
      (digits.startsWith("7") || digits.startsWith("8"))
    ) {
      digits = digits.slice(1);
    }

    digits = digits.slice(0, country.maximum);
    let formatted = "";
    let digitIndex = 0;

    for (const character of country.mask) {
      if (character === "#") {
        if (digitIndex === digits.length) break;
        formatted += digits[digitIndex];
        digitIndex += 1;
      } else if (
        (character === "(" && digitIndex === 0 && digits.length > 0) ||
        (character === ")" && digitIndex > 0) ||
        (digitIndex > 0 && digitIndex < digits.length)
      ) {
        formatted += character;
      }
    }

    phoneInput.value = formatted;
    phonePrefix.textContent = country.code;
    internationalPhone.value = digits ? `${country.code}${digits}` : "";
    phoneHint.classList.remove("is-error");

    if (!digits) {
      phoneInput.setCustomValidity("");
      phoneHint.textContent = "Введите номер выбранной страны. Лишние цифры не сохраняются.";
    } else if (digits.length < country.minimum) {
      const remaining = country.minimum - digits.length;
      phoneInput.setCustomValidity(`Не хватает ${remaining} ${remaining === 1 ? "цифры" : "цифр"}.`);
      phoneHint.textContent = `Укажите ещё ${remaining} ${remaining === 1 ? "цифру" : "цифр"} для номера с кодом ${country.code}.`;
    } else {
      phoneInput.setCustomValidity("");
      phoneHint.textContent = country.minimum === country.maximum
        ? `Номер с кодом ${country.code} заполнен полностью.`
        : `Для выбранной страны допустимо от ${country.minimum} до ${country.maximum} цифр.`;
    }
  }

  countrySelect.addEventListener("change", updatePhone);
  phoneInput.addEventListener("input", updatePhone);
}

const trainerDialog = document.querySelector(".trainer-dialog");

if (trainerDialog) {
  const dialogTitle = trainerDialog.querySelector("#trainer-dialog-title");
  const dialogImage = trainerDialog.querySelector(".trainer-dialog-image img");
  const dialogImageName = trainerDialog.querySelector(".trainer-dialog-image-caption strong");
  const dialogProfile = trainerDialog.querySelector(".trainer-dialog-profile");
  const dialogSelect = trainerDialog.querySelector(".trainer-dialog-select");
  const closeButton = trainerDialog.querySelector(".trainer-dialog-close");
  let activeButton = null;
  let closeFallback = 0;

  function closeTrainerDialog(onClosed) {
    if (!trainerDialog.open) {
      onClosed?.();
      return;
    }

    trainerDialog.classList.add("is-closing");
    const finishClose = (event) => {
      if (event && event.target !== trainerDialog) return;
      window.clearTimeout(closeFallback);
      trainerDialog.removeEventListener("animationend", finishClose);
      trainerDialog.classList.remove("is-closing");
      trainerDialog.close();
      onClosed?.();
    };

    trainerDialog.addEventListener("animationend", finishClose);
    closeFallback = window.setTimeout(() => finishClose(), 500);
  }

  document.querySelectorAll(".trainer-card").forEach((card) => {
    const button = card.querySelector(".trainer-details");
    const name = card.querySelector("h3").textContent.trim();
    const image = card.querySelector("img");
    const profile = card.querySelector(".trainer-profile");
    const selectLink = card.querySelector(".trainer-select");

    if (!button || !image || !profile) {
      throw new Error(`В карточке тренера ${name} не найдены данные профиля`);
    }

    button.setAttribute("aria-haspopup", "dialog");
    button.addEventListener("click", () => {
      activeButton = button;
      dialogTitle.textContent = button.dataset.profileTitle || name;
      dialogImageName.textContent = name;
      dialogImage.src = image.getAttribute("src");
      dialogImage.alt = name;
      dialogProfile.replaceChildren(profile.content.cloneNode(true));

      dialogProfile.querySelectorAll("p:not(.trainer-dialog-role)").forEach((paragraph) => {
        const labelEnd = paragraph.textContent.indexOf(":");
        if (labelEnd < 1 || labelEnd >= 48) return;

        const label = document.createElement("strong");
        label.textContent = paragraph.textContent.slice(0, labelEnd + 1);
        const value = document.createElement("span");
        value.textContent = paragraph.textContent.slice(labelEnd + 1).trim();
        paragraph.className = "trainer-profile-field";
        paragraph.replaceChildren(label, value);
      });

      if (selectLink) {
        const destination = new URL("membership.html", window.location.href);
        destination.searchParams.set("trainer", name);
        destination.hash = "contact";
        dialogSelect.href = destination.href;
        dialogSelect.hidden = false;
      } else {
        dialogSelect.hidden = true;
      }

      trainerDialog.classList.remove("is-closing");
      trainerDialog.showModal();
    });
  });

  closeButton?.addEventListener("click", () => closeTrainerDialog());
  trainerDialog.addEventListener("cancel", (event) => {
    event.preventDefault();
    closeTrainerDialog();
  });
  trainerDialog.addEventListener("click", (event) => {
    if (event.target === trainerDialog) closeTrainerDialog();
  });
  trainerDialog.addEventListener("close", () => {
    activeButton?.focus();
    activeButton = null;
  });
  dialogSelect?.addEventListener("click", (event) => {
    event.preventDefault();
    closeTrainerDialog(() => navigateWithTransition(dialogSelect.href));
  });
}

document.querySelectorAll(".trainer-select").forEach((link) => {
  link.addEventListener("click", (event) => {
    event.preventDefault();
    const destination = new URL("membership.html", window.location.href);
    destination.searchParams.set("trainer", link.dataset.coach);
    destination.hash = "contact";
    navigateWithTransition(destination);
  });
});

const contactForm = document.querySelector(".contact-form");
if (contactForm && phoneFormMessage) {
  const submitButton = contactForm.querySelector('button[type="submit"]');

  const submitted = new URLSearchParams(window.location.search).get("submitted");
  if (submitted === "1") {
    phoneFormMessage.textContent = "Заявка отправлена. Мы свяжемся с вами.";
  }

  contactForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    phoneFormMessage.classList.remove("is-error");
    phoneFormMessage.textContent = "";
    if (submitButton) submitButton.disabled = true;

    try {
      const response = await fetch(contactForm.action, {
        method: "POST",
        body: new FormData(contactForm),
        headers: { Accept: "application/json" },
        credentials: "same-origin",
      });
      let result;
      try {
        result = await response.json();
      } catch {
        throw new Error("Сервер вернул неожиданный ответ. Позвоните нам по телефону +7 (965) 200-44-99.");
      }

      if (!response.ok || !result.ok) {
        throw new Error(result.message || "Не удалось отправить заявку. Попробуйте ещё раз.");
      }

      phoneFormMessage.textContent = result.message;
      contactName.value = "";
      phoneInput.value = "";
      internationalPhone.value = "";
      phoneInput.setCustomValidity("");
      phoneHint.classList.remove("is-error");
      phoneHint.textContent = "Укажите номер полностью. Лишние цифры не сохраняются.";
    } catch (error) {
      phoneFormMessage.classList.add("is-error");
      phoneFormMessage.textContent =
        error instanceof TypeError
          ? "Сервер сейчас недоступен. Позвоните нам по телефону +7 (965) 200-44-99."
          : error instanceof Error
            ? error.message
            : "Не удалось связаться с сервером. Позвоните нам по телефону +7 (965) 200-44-99.";
    } finally {
      if (submitButton) submitButton.disabled = false;
    }
  });
}
