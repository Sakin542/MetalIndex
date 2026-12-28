"""Surfaces on a grid of square cells in metres: density, IDW, ordinary kriging, contours, zones, GeoTIFF."""
import warnings

import numpy as np
import shapely
from contourpy import FillType, LineType, contour_generator
from pykrige import variogram_models
from pykrige.ok import OrdinaryKriging
from scipy import stats
from scipy.ndimage import gaussian_filter
from scipy.spatial import cKDTree

from .base import Refused, nice, number, numbers, progress
from .statistics import nearest, summary

MODELS = {"spherical": variogram_models.spherical_variogram_model, "exponential": variogram_models.exponential_variogram_model, "gaussian": variogram_models.gaussian_variogram_model}
FIT_POINTS = 1500
CHUNK = 2000


class Grid:
    """Cells from the south-west corner, row by row to the north."""

    def __init__(self, bounds, cell, most):
        west, south, east, north = bounds
        self.cell = float(cell)
        self.x0, self.y0 = np.floor(west / cell) * cell, np.floor(south / cell) * cell
        self.nx, self.ny = int(np.ceil((east - self.x0) / cell)), int(np.ceil((north - self.y0) / cell))
        self.nx, self.ny = max(self.nx, 1), max(self.ny, 1)
        if self.nx * self.ny > most:
            least = smallest_cell(bounds, most)
            raise Refused(f"Cells of {cell:g} m give {self.nx * self.ny:,} cells, more than the limit of {most:,}. Use cells of at least {least:g} m.")
        self.x, self.y = self.x0 + (np.arange(self.nx) + 0.5) * cell, self.y0 + (np.arange(self.ny) + 0.5) * cell

    def centres(self):
        x, y = np.meshgrid(self.x, self.y)
        return np.column_stack([x.ravel(), y.ravel()])

    def pack(self, **layers):
        return {"x0": self.x0, "y0": self.y0, "cell": self.cell, "nx": self.nx, "ny": self.ny, **{k: None if v is None else numbers(v, 5) for k, v in layers.items()}}


def smallest_cell(bounds, most):
    size = np.sqrt((bounds[2] - bounds[0]) * (bounds[3] - bounds[1]) / most)
    step = 10 ** (np.floor(np.log10(size)) - 1)
    return float(np.ceil(size * 1.02 / step) * step)


def suggested_cell(area, n, bounds, most):
    """Half of the mean spacing of the sites (Hengl 2006), but never more cells than allowed."""
    return max(nice(0.5 * np.sqrt(area / n)), smallest_cell(bounds, most))


def density(xy, v, settings, most):
    """Quartic kernel: sites per km2, or the sum of the values per km2 when weighted."""
    r = float(settings["radius"])
    bounds = [xy[:, 0].min() - r, xy[:, 1].min() - r, xy[:, 0].max() + r, xy[:, 1].max() + r]
    grid = Grid(bounds, settings.get("cell") or max(r / 10, smallest_cell(bounds, most)), most)
    w = v if settings["weight"] == "value" else np.ones(len(xy))
    found = np.zeros(grid.nx * grid.ny)
    reach = cKDTree(grid.centres())
    centres = grid.centres()
    for i in range(0, len(xy), 200):
        progress(10 + 80 * i / len(xy))
        for j, cells in zip(range(i, i + 200), reach.query_ball_point(xy[i:i + 200], r)):
            d2 = ((centres[cells] - xy[j]) ** 2).sum(1) / r**2
            found[cells] += w[j] * 3 / np.pi * (1 - d2) ** 2 / (r / 1000) ** 2
    return {"grid": grid.pack(values=np.where(found > 0, found, np.nan))}


class Idw:
    def __init__(self, xy, y, settings):
        self.xy, self.y, self.tree = xy, y, cKDTree(xy)
        self.power, self.k = float(settings["power"]), int(settings["neighbours"])
        self.reach = float(settings.get("radius") or np.inf)

    def at(self, targets, without_self=False):
        k = min(self.k + without_self, len(self.xy))
        d, i = self.tree.query(targets, np.arange(1, k + 1), distance_upper_bound=self.reach * (1 + 1e-12))
        if without_self:
            d = np.where(i == np.arange(len(targets))[:, None], np.inf, d)
        y = np.append(self.y, 0.0)[i]
        same = d == 0
        with np.errstate(divide="ignore", invalid="ignore"):
            # Divided by the nearest distance first: d**-power of metres can leave the range of numbers.
            w = (d / d.min(1, keepdims=True)) ** -self.power
            w = np.where(np.isfinite(d), w, 0.0)
            w = np.where(same.any(1, keepdims=True), same, w)
            return (w * y).sum(1) / w.sum(1), None, None


class Kriging:
    """Ordinary kriging with the nearest sites. Solves the system of variogram values for each target."""

    def __init__(self, xy, y, settings, seed):
        self.xy, self.y, self.tree = xy, y, cKDTree(xy)
        self.k, self.model = min(int(settings["neighbours"]), len(xy)), settings["model"]
        used = np.arange(len(xy))
        if len(xy) > FIT_POINTS:
            used = np.sort(np.random.default_rng(seed).choice(len(xy), FIT_POINTS, replace=False))
        given = None if settings.get("auto", True) else {"psill": settings["sill"] - settings["nugget"], "range": settings["range"], "nugget": settings["nugget"]}
        if given is not None and given["psill"] <= 0:
            raise Refused("The sill must be larger than the nugget.")
        try:
            with warnings.catch_warnings():
                warnings.simplefilter("ignore")
                fitted = OrdinaryKriging(xy[used, 0], xy[used, 1], y[used], variogram_model=self.model, variogram_parameters=given, nlags=int(settings.get("lags", 12)), enable_plotting=False, enable_statistics=False)
        except Exception as e:
            raise Refused("No variogram could be fitted to these results. Set nugget, sill and range yourself, or use IDW.") from e
        psill, reach, nugget = (float(p) for p in fitted.variogram_model_parameters)
        if not all(np.isfinite([psill, reach, nugget])) or psill <= 0 or reach <= 0:
            raise Refused("The variogram shows no change with distance (sill or range is 0), so kriging has nothing to work with. Set nugget, sill and range yourself, or use IDW.")
        self.p = [psill, reach, nugget]
        pairs = used[:, None] if len(used) < 2 else used
        d = pair_distances(xy[pairs])
        edges = np.linspace(d.min(), d.max() + 0.001, int(settings.get("lags", 12)) + 1)
        counts = np.histogram(d, edges)[0]
        self.chart = {"lags": numbers(fitted.lags), "semivariance": numbers(fitted.semivariance), "pairs": counts[counts > 0].tolist(), "model": self.model,
                      "nugget": number(nugget), "sill": number(psill + nugget), "range": number(reach), "fitted": given is None, "points_used": len(used)}

    def gamma(self, d):
        return np.where(d == 0, 0.0, MODELS[self.model](self.p, d))

    def at(self, targets, without_self=False, report=None):
        k = min(self.k + without_self, len(self.xy))
        estimate, variance, lagrange = (np.empty(len(targets)) for _ in range(3))
        for start in range(0, len(targets), CHUNK):
            part = targets[start:start + CHUNK]
            m = len(part)
            _, i = self.tree.query(part, np.arange(1, k + 1))
            if without_self:
                own = i == np.arange(start, start + m)[:, None]
                own[~own.any(1), -1] = True
                i = i[~own].reshape(m, k - 1)
            size = i.shape[1]
            near = self.xy[i]
            a = np.ones((m, size + 1, size + 1))
            a[:, :size, :size] = self.gamma(np.sqrt(((near[:, :, None] - near[:, None]) ** 2).sum(-1)))
            a[:, size, size] = 0
            b = np.ones((m, size + 1))
            b[:, :size] = self.gamma(np.sqrt(((near - part[:, None]) ** 2).sum(-1)))
            scale = self.p[0] + self.p[2]
            a[:, :size, :size] /= scale
            b[:, :size] /= scale
            try:
                weights = np.linalg.solve(a, b[..., None])[..., 0]
            except np.linalg.LinAlgError as e:
                raise singular() from e
            if not np.isfinite(weights).all() or np.abs((a @ weights[..., None])[..., 0] - b).max() > 1e-6 or np.abs(weights[:, :size]).max() > 1e4:
                raise singular()
            estimate[start:start + m] = (weights[:, :size] * self.y[i]).sum(1)
            variance[start:start + m] = (weights * b).sum(1) * scale
            lagrange[start:start + m] = weights[:, size] * scale
            report and report((start + m) / len(targets))
        return estimate, np.maximum(variance, 0), lagrange


def singular():
    return Refused("The equations of kriging have no stable solution here (singular matrix). Sites that are very close to each other or a nugget of 0 are the usual reason: raise the nugget, choose another model, or use IDW.")


def pair_distances(xy):
    from scipy.spatial.distance import pdist
    return pdist(xy)


def scale_of(settings, v):
    """(there, back). Back gives the mean for kriging (unbiased, Cressie 1993, 3.2.40) and the weighted geometric mean for IDW."""
    if not settings.get("log"):
        return v, lambda e, s2, m: e
    if (v <= 0).any():
        raise Refused("The logarithm needs values above 0. Switch the log transform off.")
    return np.log(v), lambda e, s2, m: np.exp(e) if s2 is None else np.exp(e + s2 / 2 - m)


def errors(measured, predicted):
    ok = np.isfinite(predicted)
    e = predicted[ok] - measured[ok]
    return {"n": int(ok.sum()), "me": number(e.mean()), "mae": number(np.abs(e).mean()), "rmse": number(np.sqrt((e**2).mean())), "predicted": numbers(predicted)} if ok.any() else {"n": 0, "refused": "No site has another one within the search radius."}


def model_of(method, xy, y, settings, seed):
    return Kriging(xy, y, settings["kriging"], seed) if method == "kriging" else Idw(xy, y, settings["idw"])


def validate(xy, v, settings, seed):
    """Leave-one-out for both methods: each site is predicted from the others. The variogram is that of all sites."""
    y, back = scale_of(settings, v)
    found = {}
    for method in ("idw", "kriging"):
        try:
            found[method] = errors(v, back(*model_of(method, xy, y, settings, seed).at(xy, without_self=True)))
        except Refused as refused:
            found[method] = {"n": 0, "refused": str(refused)}
    return found


def interpolate(xy, v, area, settings, seed, most):
    """area: shapely polygon in metres, or None: the hull of the sites."""
    if len(v) < settings["least"]:
        raise Refused(f"Interpolation needs at least {settings['least']} sites with results at different places. There are {len(v)}.")
    if np.ptp(v) == 0:
        raise Refused("All sites have the same value, so there is nothing to interpolate.")
    hull = shapely.convex_hull(shapely.multipoints(xy))
    if hull.area == 0:
        raise Refused("All sites lie on one line, so no area can be interpolated.")
    own = area is None
    area = hull if own else area
    where = area if settings["extrapolate"] else shapely.intersection(area, hull)
    if where.is_empty or where.area == 0:
        raise Refused("The sites are not inside the study area.")
    bounds = where.bounds
    cell = float(settings.get("cell") or suggested_cell(where.area, len(v), bounds, most))
    grid = Grid(bounds, cell, most)
    targets = grid.centres()
    reach = float(settings.get("max_distance") or 3 * np.median(nearest(xy)))
    away = cKDTree(xy).query(targets)[0]
    shapely.prepare(where)
    shown = shapely.contains_xy(where, targets[:, 0], targets[:, 1]) & (away <= reach)
    if not shown.any():
        raise Refused("No cell lies inside the study area and near enough to a site. Use smaller cells or a larger distance.")
    progress(15)

    y, back = scale_of(settings, v)
    method = settings["method"]
    model = model_of(method, xy, y, settings, seed)
    estimate, s2, m = model.at(targets[shown], **({"report": lambda done: progress(15 + 55 * done)} if method == "kriging" else {}))
    values = back(estimate, s2, m)
    notes = []
    if (v >= 0).all() and (negative := int((values < 0).sum())):
        values = np.maximum(values, 0)
        notes.append(f"{negative} cells had an estimate below 0 and are shown as 0.")
    if own:
        notes.append("The project has no study area, so the map ends at the outline of the outermost sites.")
    full = lambda part: _spread(part, shown)
    result = {
        "method": method, "cells": int(shown.sum()), "covered_km2": number(shown.sum() * cell**2 / 1e6), "area_km2": number(area.area / 1e6), "max_distance": number(reach), "extrapolated": bool(settings["extrapolate"]),
        "summary": summary(values), "validation": validate(xy, v, settings, seed), "variogram": model.chart if method == "kriging" else None, "notes": notes, "log": bool(settings.get("log")),
        "suggested_cell": number(suggested_cell(where.area, len(v), bounds, most)),
    }
    progress(85)
    error = None if s2 is None else full(np.sqrt(s2))
    return result, grid, full(values), error, np.where(shown, away, np.nan), (None if s2 is None else full(estimate))


def _spread(part, shown):
    whole = np.full(len(shown), np.nan)
    whole[shown] = part
    return whole


def exceedance(estimate, error, limit, log):
    """Chance that the real value is above the limit, when the errors are normal (after the logarithm, if used)."""
    limit = np.log(limit) if log else limit
    with np.errstate(divide="ignore", invalid="ignore"):
        return np.where(error > 0, stats.norm.sf((limit - estimate) / error), np.where(np.isnan(estimate), np.nan, estimate > limit))


def smooth(values, grid, sigma):
    """Gaussian mean of the cells that have a value; empty cells stay empty."""
    if not sigma:
        return values
    v = values.reshape(grid.ny, grid.nx)
    has = np.isfinite(v)
    top, below = (gaussian_filter(a, sigma, mode="constant") for a in (np.where(has, v, 0.0), has.astype(float)))
    return np.where(has, np.divide(top, below, out=np.zeros_like(top), where=below > 0), np.nan).ravel()


def levels_of(values, settings):
    low, high = np.nanmin(values), np.nanmax(values)
    if settings["levels"] == "given":
        found = [float(b) for b in settings["breaks"] if low < b < high]
        if not found:
            raise Refused("The surface does not cross this limit anywhere, so there is no line to draw.")
        return found
    if low == high:
        raise Refused("The surface has the same value everywhere, so it has no contour lines.")
    step = float(settings["interval"]) if settings["levels"] == "fixed" else nice((high - low) / 5)
    found = np.arange(np.ceil(low / step), np.floor(high / step) + 1) * step
    found = [float(f"{b:.12g}") for b in found if low < b < high]
    if len(found) > 60:
        raise Refused(f"An interval of {step:g} gives {len(found)} lines. Use a larger interval.")
    if not found:
        raise Refused("The interval is larger than the range of the surface. Use a smaller interval.")
    return found


def contours(values, grid, settings, projection):
    values = smooth(values, grid, float(settings.get("smoothing") or 0))
    levels = levels_of(values, settings)
    z = np.ma.masked_invalid(values.reshape(grid.ny, grid.nx))
    if min(z.shape) < 2:
        raise Refused("The grid is too small for contour lines. Use smaller cells.")
    lines = []
    generator = contour_generator(grid.x, grid.y, z, line_type=LineType.Separate, fill_type=FillType.OuterOffset)
    for level in levels:
        parts = [shapely.linestrings(p) for p in generator.lines(level) if len(p) > 1]
        if parts:
            lines.append({"level": level, "geometry": projection.to_geojson(shapely.multilinestrings(parts))})
    bands = []
    if settings.get("filled"):
        ends = [np.nanmin(values) - 1, *levels, np.nanmax(values) + 1]
        for low, high in zip(ends, ends[1:]):
            points, offsets = generator.filled(low, high)
            areas = [shapely.Polygon(p[o[0]:o[1]], [p[a:b] for a, b in zip(o[1:], o[2:])]) for p, o in zip(points, offsets)]
            if areas:
                bands.append({"from": None if low == ends[0] else low, "to": None if high == ends[-1] else high, "geometry": projection.to_geojson(shapely.multipolygons(areas))})
    return {"levels": levels, "lines": lines, "bands": bands, "smoothing": float(settings.get("smoothing") or 0)}


def outline(mask, grid):
    """The cells of a mask as one shape with holes."""
    from rasterio.features import shapes
    from rasterio.transform import Affine
    found = shapes(mask.reshape(grid.ny, grid.nx).astype("uint8"), mask=mask.reshape(grid.ny, grid.nx), transform=Affine(grid.cell, 0, grid.x0, 0, grid.cell, grid.y0))
    parts = [shapely.Polygon(s["coordinates"][0], s["coordinates"][1:]) for s, _ in found]
    return shapely.multipolygons(parts)


def zones(values, grid, breaks, xy, v, area_km2, away, estimate, error, log, projection, districts):
    has = np.isfinite(values)
    kind = np.digitize(np.where(has, values, 0), breaks, right=True)
    own = np.digitize(v, breaks, right=True)
    column, row = ((xy - [grid.x0, grid.y0]) // grid.cell).astype(int).T
    inside = (column >= 0) & (row >= 0) & (column < grid.nx) & (row < grid.ny)
    at = np.where(inside, np.clip(row, 0, grid.ny - 1) * grid.nx + np.clip(column, 0, grid.nx - 1), 0)
    inside &= has[at]
    rows = []
    for k in range(len(breaks) + 1):
        mask = has & (kind == k)
        here = inside & (kind[at] == k)
        shape = outline(mask, grid) if mask.any() else None
        km2 = mask.sum() * grid.cell**2 / 1e6
        places = [] if shape is None or not districts else [
            {"name": d["name"], "level": d["level"], "km2": number(shapely.intersection(shapely.make_valid(d["shape"]), shape).area / 1e6)} for d in districts if d["shape"].intersects(shape)]
        rows.append({"class": k, "km2": number(km2), "share_of_covered": number(mask.sum() / has.sum()), "share_of_area": number(km2 / area_km2), "sites_inside": int(here.sum()), "sites_measured": int((own == k).sum()),
                     "sites_agree": int((here & (own == k)).sum()), "areas": [p for p in places if p["km2"]], "geometry": None if shape is None else projection.to_geojson(shape)})
    if error is not None:
        # One standard error up or down leads into another zone.
        there = (lambda x: np.log(x)) if log else (lambda x: x)
        ends = [there(b) for b in breaks if not log or b > 0]
        with np.errstate(invalid="ignore"):
            unsure = has & (np.digitize(np.where(has, estimate - error, 0), ends, right=True) != np.digitize(np.where(has, estimate + error, 0), ends, right=True))
    else:
        unsure = has & (away > np.median(nearest(xy)))
    return {"zones": rows, "covered_km2": number(has.sum() * grid.cell**2 / 1e6), "uncertain": {"km2": number(unsure.sum() * grid.cell**2 / 1e6), "rule": "standard_error" if error is not None else "distance", "geometry": projection.to_geojson(outline(unsure, grid)) if unsure.any() else None}}


def geotiff(grid, proj4, tags, path):
    import rasterio
    from rasterio.transform import Affine
    layers = [(name, grid[name]) for name in ("values", "error", "distance", "chance") if grid.get(name)]
    with rasterio.open(path, "w", driver="GTiff", width=grid["nx"], height=grid["ny"], count=len(layers), dtype="float32", nodata=-9999.0, crs=proj4, compress="deflate",
                       transform=Affine(grid["cell"], 0, grid["x0"], 0, -grid["cell"], grid["y0"] + grid["ny"] * grid["cell"])) as file:
        for band, (name, values) in enumerate(layers, 1):
            data = np.array([-9999.0 if x is None else x for x in values], "float32").reshape(grid["ny"], grid["nx"])
            file.write(data[::-1], band)
            file.set_band_description(band, name)
        file.update_tags(**tags)
