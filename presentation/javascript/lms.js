/* LMS behaviour: navigation conditions, the conditions editor, CSV export of learner tables, confirmations. */
(() => {
  if (window.lmsInitialised) return
  window.lmsInitialised = true

  const checkConditions = async (link) => {
    if (link.dataset.checking || !link.classList.contains('lms-disabled')) return
    link.dataset.checking = '1'
    link.classList.add('lms-wait')
    const helper = document.getElementById(`${link.dataset.id}_conditions_helper`)
    const show = (state, html) => {
      if (!helper) return
      helper.hidden = false
      helper.classList.toggle('lms-conditions-helper--ok', state === 'success')
      helper.querySelector('.lms-conditions-helper__icon--error').hidden = state === 'success'
      helper.querySelector('.lms-conditions-helper__icon--success').hidden = state !== 'success'
      helper.querySelector('.lms-conditions-helper__message').innerHTML = html
    }
    try {
      const response = await fetch(link.dataset.conditionsUrl, { credentials: 'same-origin' })
      const data = await response.json()
      if (data.conditionsMet && data.url) {
        if (data.reactionsNeeded) window.blockReactionRemove = true
        link.href = data.url
        link.classList.remove('lms-disabled')
        link.removeAttribute('aria-disabled')
        show('success', '')
      } else if (data.errorStatus) {
        console.error(data.formattedMessages)
        show('error', helper.querySelector('.lms-conditions-helper__error').innerHTML)
      } else {
        show('error', data.formattedMessages || '')
      }
    } catch (error) {
      console.error(error)
      if (helper) show('error', helper.querySelector('.lms-conditions-helper__error').innerHTML)
    } finally {
      link.classList.remove('lms-wait')
      delete link.dataset.checking
    }
  }

  const exportTable = (table, filename) => {
    const quote = (text) => `"${text.replace(/\s+/g, ' ').trim().replace(/"/g, '""')}"`
    const rows = [...table.querySelectorAll('tr')]
      .filter((row) => row.offsetParent !== null || !row.hidden)
      .map((row) => [...row.querySelectorAll('td, th')].map((cell) => quote(cell.textContent)).join(','))
    const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(blob)
    link.download = filename
    document.body.appendChild(link)
    link.click()
    link.remove()
    URL.revokeObjectURL(link.href)
  }

  let uniqueId = 0
  const initConditionsEditor = (editor) => {
    if (editor.dataset.ready) return
    editor.dataset.ready = '1'
    const id = editor.dataset.lmsConditions
    const list = editor.querySelector('.lms-conditions-editor__list')
    const template = (selector) => editor.querySelector(`template[${selector}]`)

    const addScope = (scopeContainer, conditionId, value) => {
      if (!value) return
      const ul = scopeContainer.querySelector('.lms-condition__scope-list')
      ul.querySelector('.lms-condition__scope-empty').hidden = true
      const li = document.createElement('li')
      const input = document.createElement('input')
      input.type = 'hidden'
      input.name = `${id}[scope][${conditionId}][${ul.querySelectorAll('input').length}]`
      input.value = value
      const remove = document.createElement('button')
      remove.type = 'button'
      remove.className = 'yw-btn yw-btn--sm lms-condition__scope-remove'
      remove.textContent = '×'
      remove.addEventListener('click', () => {
        li.remove()
        ul.querySelector('.lms-condition__scope-empty').hidden = ul.querySelectorAll('input').length > 0
      })
      li.append(value, ' ', remove, input)
      ul.appendChild(li)
    }

    const addCondition = (type, values = {}) => {
      const source = template(`data-condition="${type}"`)
      if (!source) return
      uniqueId += 1
      const conditionId = uniqueId
      const condition = source.content.firstElementChild.cloneNode(true)
      condition.querySelectorAll('[data-name]').forEach((input) => {
        const name = input.dataset.name
        const bracket = name.indexOf('[')
        const base = bracket === -1 ? name : name.slice(0, bracket)
        const rest = bracket === -1 ? '' : name.slice(bracket)
        input.name = `${id}[${base}]${rest}[${conditionId}]`
        if (input.dataset.key && values[input.dataset.key] !== undefined) input.value = values[input.dataset.key]
      })
      const head = condition.querySelector('.lms-condition__head')
      const remove = template('data-part="remove"').content.firstElementChild.cloneNode(true)
      remove.addEventListener('click', () => condition.remove())
      head.appendChild(remove)
      const scope = template('data-part="scope"').content.firstElementChild.cloneNode(true)
      scope.querySelector('select').addEventListener('change', (event) => {
        addScope(scope, conditionId, event.target.value)
        event.target.selectedIndex = 0
      })
      condition.appendChild(scope)
      ;(values.scope || []).forEach((item) => addScope(scope, conditionId, `${item.course || '*'}/${item.module || '*'}`))
      list.appendChild(condition)
    }

    editor.querySelector('.lms-conditions-editor__select').addEventListener('change', (event) => {
      addCondition(event.target.value)
      event.target.selectedIndex = 0
    })
    let initial = []
    try {
      initial = JSON.parse(editor.dataset.value || '[]')
    } catch (error) {
      initial = []
    }
    if (Array.isArray(initial)) initial.forEach((item) => item && item.condition && addCondition(item.condition, item))
  }

  const init = (root = document) => {
    root.querySelectorAll('[data-lms-conditions]').forEach(initConditionsEditor)
  }

  document.addEventListener('mouseover', (event) => {
    const link = event.target.closest('.lms-conditions-link')
    if (link) checkConditions(link)
  })
  document.addEventListener('focusin', (event) => {
    const link = event.target.closest('.lms-conditions-link')
    if (link) checkConditions(link)
  })
  document.addEventListener('click', (event) => {
    const disabled = event.target.closest('a.lms-disabled')
    if (disabled) {
      event.preventDefault()
      if (disabled.classList.contains('lms-conditions-link')) checkConditions(disabled)
      return
    }
    const exporter = event.target.closest('.lms-export-table')
    if (exporter) {
      const table = document.getElementById(exporter.dataset.table)
      if (table) exportTable(table, exporter.dataset.filename)
      return
    }
    const confirmed = event.target.closest('[data-lms-confirm]')
    if (confirmed && !window.confirm(confirmed.dataset.lmsConfirm)) event.preventDefault()
  })
  document.addEventListener('yw-modal-open', () => init())
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => init())
  } else {
    init()
  }
})()
