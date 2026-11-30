import { useEffect, useState, type FormEvent } from 'react'
import {
  ApiError,
  completeTwoFactorChallenge,
  currentSession,
  login,
  logout,
} from './api/session'
import './App.css'
import './PortalLogin.css'

const portalRoot = document.getElementById('root')
const portalAccessEnabled = portalRoot?.dataset.portalAccess === 'synthetic'

export function PortalLogin() {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [challengeCode, setChallengeCode] = useState('')
  const [useRecoveryCode, setUseRecoveryCode] = useState(false)
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [requiresTwoFactor, setRequiresTwoFactor] = useState(false)
  const [requiresSignInAgain, setRequiresSignInAgain] = useState(false)
  const [checkingSession, setCheckingSession] = useState(portalAccessEnabled)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (!portalAccessEnabled) return

    let active = true
    currentSession()
      .then((session) => {
        if (!active) return
        if (session.mfa === 'sign_in_again') {
          setRequiresSignInAgain(true)
          return
        }
        window.location.replace('/')
      })
      .catch((cause: unknown) => {
        if (active && !(cause instanceof ApiError && cause.status === 401)) {
          setError('Could not check your session. Check your connection and try again.')
        }
      })
      .finally(() => {
        if (active) setCheckingSession(false)
      })

    return () => {
      active = false
    }
  }, [])

  async function handleLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError(null)
    setIsSubmitting(true)

    try {
      const response = await login(email, password)

      if (response.two_factor) {
        setRequiresTwoFactor(true)
        setPassword('')
        return
      }

      window.location.assign('/')
    } catch {
      setError('Sign-in could not be completed. Check your details and try again.')
    } finally {
      setIsSubmitting(false)
    }
  }

  async function handleTwoFactorChallenge(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError(null)
    setIsSubmitting(true)

    try {
      await completeTwoFactorChallenge(challengeCode, useRecoveryCode)
      window.location.assign('/')
    } catch {
      setError('The verification code could not be confirmed. Try again.')
    } finally {
      setIsSubmitting(false)
    }
  }

  async function handleSignOut() {
    setError(null)
    setIsSubmitting(true)

    try {
      await logout()
      setRequiresSignInAgain(false)
    } catch {
      setError('Could not sign out. Try again.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <main className="portal-login-page">
      <section className="auth-card portal-login-card" aria-labelledby="login-title">
        <a className="portal-login-brand" href="/" aria-label="MediSphere home">
          <img className="brand-logo" src="/medisphere-logo.png" alt="" />
          <span>Medi<span className="brand-accent">Sphere</span><small>PLATFORM</small></span>
        </a>

        {!portalAccessEnabled ? (
          <div className="portal-login-unavailable" role="status">
            <p className="eyebrow">SECURE PORTAL</p>
            <h1 id="login-title">Sign-in is unavailable</h1>
            <p>Portal access is not enabled for this deployment. Contact the MediSphere team for product and rollout updates.</p>
            <a className="button button-primary auth-submit" href="/">Return to MediSphere <span aria-hidden="true">→</span></a>
          </div>
        ) : checkingSession ? (
          <p className="auth-intro" role="status">Checking your session...</p>
        ) : requiresSignInAgain ? (
          <div className="portal-login-unavailable">
            <p className="eyebrow">SECURE PORTAL</p>
            <h1 id="login-title">Sign in again</h1>
            <p>To protect your account, sign out and sign in again with your authenticator code.</p>
            <button className="button button-primary auth-submit" disabled={isSubmitting} onClick={() => { void handleSignOut() }} type="button">
              {isSubmitting ? 'Signing out...' : 'Sign out'}
            </button>
          </div>
        ) : requiresTwoFactor ? (
          <>
            <p className="eyebrow">SECURE PORTAL</p>
            <h1 id="login-title">Verify your sign-in</h1>
            <p className="auth-intro">Enter your {useRecoveryCode ? 'recovery code' : 'authenticator code'} to continue.</p>
            <form className="auth-form" onSubmit={handleTwoFactorChallenge}>
              <label htmlFor="verification-code">{useRecoveryCode ? 'Recovery code' : 'Authenticator code'}</label>
              <input autoComplete="one-time-code" id="verification-code" onChange={(event) => setChallengeCode(event.target.value)} required value={challengeCode} />
              <label className="checkbox" htmlFor="recovery-code">
                <input checked={useRecoveryCode} id="recovery-code" onChange={(event) => { setUseRecoveryCode(event.target.checked); setChallengeCode(''); setError(null) }} type="checkbox" />
                Use a recovery code
              </label>
              <button className="button button-primary auth-submit" disabled={isSubmitting} type="submit">
                {isSubmitting ? 'Verifying...' : 'Verify sign-in'} <span aria-hidden="true">→</span>
              </button>
            </form>
          </>
        ) : (
          <>
            <p className="eyebrow">SECURE PORTAL</p>
            <h1 id="login-title">Sign in to MediSphere</h1>
            <p className="auth-intro">Use your administrator account to continue.</p>
            <form className="auth-form" onSubmit={handleLogin}>
              <label htmlFor="email">Email address</label>
              <input autoComplete="username" id="email" onChange={(event) => setEmail(event.target.value)} placeholder="you@organization.com" required type="email" value={email} />
              <label htmlFor="password">Password</label>
              <input autoComplete="current-password" id="password" onChange={(event) => setPassword(event.target.value)} placeholder="Enter your password" required type="password" value={password} />
              <button className="button button-primary auth-submit" disabled={isSubmitting} type="submit">
                {isSubmitting ? 'Signing in...' : 'Sign in'} <span aria-hidden="true">→</span>
              </button>
            </form>
          </>
        )}

        {error && <p className="auth-error" role="alert">{error}</p>}
        <p className="auth-footer">Need access? Contact your organization administrator.</p>
        <a className="portal-login-back" href="/">Back to MediSphere</a>
      </section>
    </main>
  )
}
