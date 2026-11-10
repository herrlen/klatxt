import type { Metadata, Viewport } from "next";
import { Suspense } from "react";
import { Matomo } from "@/components/Matomo";
import { env } from "@/lib/env";
import "./globals.css";

export const metadata: Metadata = {
  title: "Klatxt – KI, betrieben in Deutschland",
  description: "KI-Chat aus deutschen Rechenzentren.",
  robots: { index: false, follow: false },
  icons: { icon: "/favicon-32x32.png", apple: "/apple-touch-icon-180x180.png" },
};

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
  themeColor: [
    { media: "(prefers-color-scheme: light)", color: "#faf8f5" },
    { media: "(prefers-color-scheme: dark)", color: "#151514" },
  ],
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  const { MATOMO_URL, MATOMO_SITE_ID } = env();
  return (
    <html lang="de">
      <body>
        {children}
        {MATOMO_URL && MATOMO_SITE_ID && (
          <Suspense fallback={null}>
            <Matomo url={MATOMO_URL} siteId={MATOMO_SITE_ID} />
          </Suspense>
        )}
      </body>
    </html>
  );
}
