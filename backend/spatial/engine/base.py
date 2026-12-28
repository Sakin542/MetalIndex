"""Errors, progress and the map projection that all calculations share."""
import sys

import numpy as np
import shapely


class Refused(Exception):
    """The question cannot be answered with these data or settings. The text is shown to the person."""


def progress(percent):
    print(f"P {int(percent)}", file=sys.stderr, flush=True)


class Projection:
    """
    Lambert azimuthal equal-area on WGS 84 (EPSG method 9820): exact areas, lengths within 0.1 % up to 500 km
    from the centre. The same formulas as App\\Support\\Sampling\\Projection (IOGP 7-2; Snyder 1987, chapter 24).
    """

    A, E2 = 6378137.0, 0.0066943799901413165

    def __init__(self, lng, lat):
        self.lng, self.lat = lng, lat
        self.qp = self._q(1.0)
        self.radius = self.A * np.sqrt(self.qp / 2)
        s = np.sin(np.radians(lat))
        self.sin = self._q(s) / self.qp
        self.cos = np.sqrt(1 - self.sin**2)
        self.d = self.A * np.cos(np.radians(lat)) / np.sqrt(1 - self.E2 * s**2) / (self.radius * self.cos)

    def _q(self, sin):
        e = np.sqrt(self.E2)
        return (1 - self.E2) * (sin / (1 - self.E2 * sin**2) - np.log((1 - e * sin) / (1 + e * sin)) / (2 * e))

    def forward(self, lng, lat):
        """Metres east and north of the centre."""
        lng, lat = np.asarray(lng, float), np.asarray(lat, float)
        sin = self._q(np.sin(np.radians(lat))) / self.qp
        cos = np.sqrt(np.maximum(0, 1 - sin**2))
        turn = np.radians(lng - self.lng)
        b = self.radius * np.sqrt(2 / (1 + self.sin * sin + self.cos * cos * np.cos(turn)))
        return b * self.d * cos * np.sin(turn), b / self.d * (self.cos * sin - self.sin * cos * np.cos(turn))

    def inverse(self, x, y):
        x, y = np.asarray(x, float), np.asarray(y, float)
        rho = np.maximum(np.hypot(x / self.d, self.d * y), 1e-9)
        c = 2 * np.arcsin(rho / (2 * self.radius))
        beta = np.arcsin(np.cos(c) * self.sin + self.d * y * np.sin(c) * self.cos / rho)
        turn = np.arctan2(x * np.sin(c), self.d * rho * self.cos * np.cos(c) - self.d**2 * y * self.sin * np.sin(c))
        e = self.E2
        lat = (beta + (e / 3 + 31 * e**2 / 180 + 517 * e**3 / 5040) * np.sin(2 * beta)
               + (23 * e**2 / 360 + 251 * e**3 / 3780) * np.sin(4 * beta) + 761 * e**3 / 45360 * np.sin(6 * beta))
        return self.lng + np.degrees(turn), np.degrees(lat)

    def to_metres(self, geometries):
        # A line between two far points is straight in degrees, not in metres: a point at least every 0.02 degrees keeps it within 0.1 m.
        return shapely.transform(shapely.segmentize(geometries, 0.02), lambda c: np.column_stack(self.forward(c[:, 0], c[:, 1])))

    def to_geojson(self, geometry):
        """Rounded to about 0.1 m."""
        turned = shapely.transform(geometry, lambda c: np.round(np.column_stack(self.inverse(c[:, 0], c[:, 1])), 6))
        import json
        return json.loads(shapely.to_geojson(turned))

    @property
    def proj4(self):
        return f"+proj=laea +lat_0={self.lat!r} +lon_0={self.lng!r} +x_0=0 +y_0=0 +datum=WGS84 +units=m +no_defs"


def number(value, digits=8):
    """A number for JSON; None for what is not one."""
    value = float(value)
    return float(f"{value:.{digits}g}") if np.isfinite(value) else None


def numbers(values, digits=6):
    return [number(v, digits) for v in np.asarray(values, float).ravel()]


def nice(value):
    """The nearest of 1, 2, 5 x 10^n below the value."""
    step = 10 ** np.floor(np.log10(value))
    return float(next(n * step for n in (5, 2, 1) if n * step <= value * (1 + 1e-9)))
