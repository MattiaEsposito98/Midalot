import { Suspense } from "react"
import { Outlet } from "react-router-dom"
import PageLoader from "../components/PageLoader"
import PrivateNavbar from "../components/private/PrivateNavbar"

function PrivateLayout() {
  return (
    <div className="min-vh-100">
      <PrivateNavbar />
      <main className="container-wide py-4">
        <Suspense fallback={<PageLoader />}>
          <Outlet />
        </Suspense>
      </main>
    </div>
  )
}

export default PrivateLayout
