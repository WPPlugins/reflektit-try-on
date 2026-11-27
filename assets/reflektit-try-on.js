/* Reflektit Try-On for WordPress (ADR-0264). Loads Reflektit's SDK on the first press
   and opens its popup with the product inline. The popup owns consent and every
   request; this file sends nothing itself. */
(() => {
  const config = window.reflektitTryOn
  if (!config) return
  let loading = null

  // One shared promise; reset on failure so the next press retries.
  function loadSdk() {
    if (window.Reflektit?.open) return Promise.resolve(window.Reflektit)
    loading ??= new Promise((resolve, reject) => {
      const script = document.createElement('script')
      script.src = `${config.origin}/sdk/reflektit.js`
      script.dataset.website = config.website
      script.dataset.mode = 'photo'
      script.async = true
      script.onload = () => (window.Reflektit?.open ? resolve(window.Reflektit) : reject(new Error('Reflektit missing')))
      script.onerror = () => reject(new Error('Reflektit SDK failed to load'))
      document.head.append(script)
    }).catch(error => { loading = null; throw error })
    return loading
  }

  document.addEventListener('click', async event => {
    const button = event.target.closest?.('[data-reflektit]')
    if (!button || button.getAttribute('aria-busy') === 'true') return
    const error = button.parentElement.querySelector('.reflektit-try-on-error')
    error.hidden = true
    button.setAttribute('aria-busy', 'true')
    try {
      const { sku, category, placement, ...item } = JSON.parse(button.dataset.reflektit)
      const sdk = await loadSdk()
      await sdk.open({ sku, category, placement, item, opener: button })
    } catch (failure) {
      console.warn('[Reflektit]', failure)
      error.textContent = config.failed
      error.hidden = false
    } finally {
      button.removeAttribute('aria-busy')
    }
  })
})()
