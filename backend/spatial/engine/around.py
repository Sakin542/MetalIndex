"""Buffers around shapes and distances to them, in metres."""
import numpy as np
import shapely
from scipy import stats
from scipy.spatial import cKDTree

from .base import Refused, number, numbers, progress
from .statistics import summary


def _rows(v, d, rings, limit):
    rows, low = [], -1.0
    for r in rings:
        here = (d > low) & (d <= r)
        rows.append({"to": r, "from": max(low, 0), **(summary(v[here], limit) if here.any() else {"count": 0})})
        low = r
    return rows


def _compare(v, inside, limit):
    """Mann-Whitney U, two-sided: no assumption about the shape of the distribution."""
    a, b = v[inside], v[~inside]
    row = {"inside": summary(a, limit) if len(a) else {"count": 0}, "outside": summary(b, limit) if len(b) else {"count": 0}, "test": "mann_whitney_u"}
    if min(len(a), len(b)) < 3:
        return {**row, "refused": "Both groups need at least 3 sites."}
    if np.ptp(v) == 0:
        return {**row, "refused": "All values are the same."}
    u, p = stats.mannwhitneyu(a, b, alternative="two-sided")
    return {**row, "u": number(u), "p": number(p), "small": bool(min(len(a), len(b)) < 10)}


def buffers(xy, v, sources, own, settings, land, projection):
    """
    sources: shapes in metres; own: for each source the index of the site it stands for, or None.
    A site is in the ring of its distance to the source. Merged: to the nearest source, so it counts once.
    """
    if not len(sources):
        raise Refused("There is nothing to draw a buffer around here. Choose other shapes.")
    rings = sorted(float(r) for r in settings["rings"])
    limit = settings.get("limit")
    points = shapely.points(xy)
    is_source = np.zeros(len(v), bool)
    is_source[[i for i in own if i is not None]] = True
    tree = shapely.STRtree(sources)
    (at, _), d = tree.query_nearest(points, return_distance=True, all_matches=False)
    away = np.empty(len(v))
    away[at] = d
    used = ~is_source
    result = {"merged": bool(settings["merged"]), "sources": len(sources), "excluded_sources": int(is_source.sum()), "distances": numbers(away), "rings": _rows(v[used], away[used], rings, limit),
              "compare": _compare(v[used], away[used] <= rings[-1], limit)}
    progress(30)
    shapes = [shapely.union_all(shapely.buffer(sources, r, quad_segs=16)) for r in rings]
    bands = [shapes[0], *(shapely.difference(b, a) for a, b in zip(shapes, shapes[1:]))]
    progress(60)
    for row, band in zip(result["rings"], bands):
        row["km2"] = number(band.area / 1e6)
        row["geometry"] = projection.to_geojson(shapely.simplify(band, rings[0] / 1000))
        if land is not None:
            row["land_use"] = _land(band, land)
    if not settings["merged"]:
        if len(sources) > 200:
            raise Refused(f"There are {len(sources)} shapes. Separate buffers work for up to 200: merge them, or choose fewer.")
        result["separate"] = []
        for i, (shape, me) in enumerate(zip(sources, own)):
            others = np.arange(len(v)) != (-1 if me is None else me)
            result["separate"].append({"source": i, "rings": _rows(v[others], shapely.distance(points[others], shape), rings, limit)})
    return result


def _land(band, land):
    shapes, classes, tree = land
    hits = tree.query(band, predicate="intersects")
    rows = []
    for name in sorted({classes[i] for i in hits}):
        # Shapes of one class can overlap: joined first, so no square metre counts twice.
        km2 = shapely.union_all(shapely.intersection([shapes[i] for i in hits if classes[i] == name], band)).area / 1e6
        rows.append({"class": name, "km2": number(km2), "share": number(km2 / (band.area / 1e6))})
    return sorted(rows, key=lambda r: -r["km2"])


def distances(xy, v, targets, search):
    """targets: [{key, shapes, names}]. Farther than the search distance is not known: a nearer shape may lie outside of what was read."""
    points = shapely.points(xy)
    rows = []
    for t, target in enumerate(targets):
        progress(20 + 70 * t / max(1, len(targets)))
        d, names = np.full(len(v), np.nan), [None] * len(v)
        if len(target["shapes"]):
            (at, which), found = shapely.STRtree(target["shapes"]).query_nearest(points, return_distance=True, all_matches=False)
            near = found <= search
            d[at[near]] = found[near]
            for a, w in zip(at[near], which[near]):
                names[a] = target["names"][w]
        has = np.isfinite(d)
        row = {"key": target["key"], "metres": numbers(d), "names": names, "found": int(has.sum())}
        if has.sum() < 5:
            row["refused"] = "Fewer than 5 sites have one within the search distance."
        elif np.ptp(d[has]) == 0 or np.ptp(v[has]) == 0:
            row["refused"] = "All distances or all values are the same."
        else:
            rho, p = stats.spearmanr(d[has], v[has])
            row.update(rho=number(rho), p=number(p), n=int(has.sum()))
        rows.append(row)
    result = {"targets": rows, "search": search}
    if len(xy) > 1:
        between = cKDTree(xy).query(xy, 2)
        result["neighbours"] = {"metres": numbers(between[0][:, 1]), "nearest": between[1][:, 1].tolist(), **{k: number(f(between[0][:, 1])) for k, f in {"min": np.min, "mean": np.mean, "median": np.median, "max": np.max}.items()}}
    return result
