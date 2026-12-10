import { __ } from '@wordpress/i18n'

const VIA_CEP_URL = 'https://viacep.com.br/ws/'

let currentRequest = null

let cepHintTimeout = null

export async function getAddressByCep (cep) {
    const digits = String(cep).replace(/\D/g, '')

    if (digits.length !== 8) {
        throw new Error('invalid_cep')
    }

    currentRequest?.abort()
    currentRequest = new AbortController()

    let response

    try {
        response = await fetch(`${VIA_CEP_URL}${digits}/json/`, { signal: currentRequest.signal })
    } catch (err) {
        if (err.name === 'AbortError') {
            throw err
        }
        throw new Error('request_failed')
    }

    if (!response.ok) {
        throw new Error('request_failed')
    }

    const address = await response.json()

    if (address.erro) {
        throw new Error('not_found')
    }

    return address
}

function setFieldValue (selector, value, { overwrite = true } = {}) {
    const field = document.querySelector(selector)

    if (!field) {
        return null
    }

    if (overwrite || !field.value) {
        field.value = value
        field.dispatchEvent(new Event('change', { bubbles: true }))
    }

    return field
}

export function applyAddressToForm (address) {
    setFieldValue('input#end_logradouro', address.logradouro ?? '')
    setFieldValue('input#end_bairro', address.bairro ?? '')
    setFieldValue('input#end_cidade', address.localidade ?? '')
    setFieldValue('select#end_estado', address.uf ?? '')
    setFieldValue('input#end_complemento', address.complemento ?? '', { overwrite: false })

    const numberField = document.querySelector('input#end_numero')
    numberField?.focus()
}

/**
 * Suggest the municipalities of the selected state while typing the city (IBGE public API, cached per UF in memory). Datalist is a suggestion
 * only: values from prefill or the CRM are never blocked, and a failed request just leaves the field as free text. Idempotent.
 */
export function bindCityAutocomplete () {
    const stateSelect = document.querySelector('select#end_estado')
    const cityInput = document.querySelector('input#end_cidade')

    if (!stateSelect || !cityInput || cityInput.dataset.cityBound) {
        return
    }

    cityInput.dataset.cityBound = 'true'

    let datalist = document.querySelector('#end_cidade__options')

    if (!datalist) {
        datalist = document.createElement('datalist')
        datalist.id = 'end_cidade__options'
        cityInput.after(datalist)
    }

    cityInput.setAttribute('list', 'end_cidade__options')

    const populateCities = async () => {
        const uf = stateSelect.value

        if (!uf) {
            return
        }

        try {
            const cities = await getCitiesByUf(uf)
            const fragment = document.createDocumentFragment()

            cities.forEach((city) => {
                const option = document.createElement('option')
                option.value = city
                fragment.appendChild(option)
            })

            datalist.replaceChildren(fragment)
        } catch (err) {
            // Silent degradation: the field stays free text.
        }
    }

    // Prefill (server-side or ViaCEP) may already have a state selected.
    populateCities()

    stateSelect.addEventListener('change', populateCities)
}

const IBGE_MUNICIPIOS_URL = 'https://servicodados.ibge.gov.br/api/v1/localidades/estados/'

const cityCacheByUf = {}

async function getCitiesByUf (uf) {
    if (cityCacheByUf[uf]) {
        return cityCacheByUf[uf]
    }

    const response = await fetch(`${IBGE_MUNICIPIOS_URL}${uf}/municipios?orderBy=nome`)

    if (!response.ok) {
        throw new Error('request_failed')
    }

    const municipalities = await response.json()
    cityCacheByUf[uf] = municipalities.map((municipality) => municipality.nome)

    return cityCacheByUf[uf]
}

/**
 * Wire the CEP field of a hacklabr form to fetch the address from ViaCEP
 * and fill the remaining address fields automatically. Idempotent: the
 * field is bound only once, even if called by multiple scripts.
 */
export function bindCepAutocomplete () {
    const cepInput = document.querySelector('#end_cep')

    if (!cepInput || cepInput.dataset.cepBound) {
        return
    }

    cepInput.dataset.cepBound = 'true'

    const cepHint = document.querySelector('#end_cep__hint')
    if (cepHint) {
        cepHint.dataset.default = cepHint.textContent
    }

    cepInput.addEventListener('hacklabr:change', async (event) => {
        const cep = String(event.data ?? '').replace(/\D/g, '')

        if (cep.length !== 8) {
            return
        }

        const hint = document.querySelector('#end_cep__hint')

        try {
            if (hint) {
                clearTimeout(cepHintTimeout)
                hint.textContent = __('Searching address...', 'hacklabr')
            }

            const address = await getAddressByCep(cep)
            applyAddressToForm(address)

            if (hint) {
                hint.textContent = hint.dataset.default ?? ''
            }
        } catch (err) {
            if (err.name === 'AbortError') {
                return
            }

            if (hint) {
                hint.textContent = __('Address not found for this ZIP code. Please fill it in manually.', 'hacklabr')
                cepHintTimeout = setTimeout(() => {
                    hint.textContent = hint.dataset.default ?? ''
                }, 6000)
            }
        }
    })
}
