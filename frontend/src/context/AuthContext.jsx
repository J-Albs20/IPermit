import { createContext, useContext, useEffect, useState } from "react";
import api, { getCsrfCookie } from "../lib/api";

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api
      .get("/me")
      .then((res) => setUser(res.data.user))
      .catch(() => setUser(null))
      .finally(() => setLoading(false));
  }, []);

  const signIn = async (email, password) => {
    try {
      await getCsrfCookie();
      await api.post("/login", { email, password });
      const res = await api.get("/me");
      setUser(res.data.user);
      return { ok: true };
    } catch (err) {
      const s = err.response?.status;
      return { ok: false, error: s === 422 || s === 401 ? "Incorrect email or password." : s === 429 ? "Too many attempts. Try again in a minute." : "Unable to reach the server. Please try again." };
    }
  };

  const signOut = async () => {
    try {
      await api.post("/logout");
    } catch {
      /* clear local state regardless */
    }
    setUser(null);
  };

  return <AuthContext.Provider value={{ user, loading, signIn, signOut, updateUser: setUser, isAdmin: user?.role === "admin" }}>{children}</AuthContext.Provider>;
}

export const useAuth = () => useContext(AuthContext);
