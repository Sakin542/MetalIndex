"""Summary, classes, Moran's I and hotspots. Formulas and references: SPATIAL.md in the root of the repository."""
import numpy as np
from scipy import sparse, stats
from scipy.spatial import cKDTree

from .base import Refused, number, numbers, progress

MAX_PAIRS = 2_000_000


def summary(v, limit=None):
    mean, sd = v.mean(), v.std(ddof=1) if len(v) > 1 else np.nan
    return {
        "count": len(v), "min": number(v.min()), "max": number(v.max()), "mean": number(mean), "median": number(np.median(v)),
        "sd": number(sd), "cv": number(sd / mean) if mean > 0 else None,
        "above_limit": None if limit is None else int((v > limit).sum()), "share_above": None if limit is None else number((v > limit).mean()),
    }


def natural_breaks(v, k):
    """Fisher's exact optimum (Jenks natural breaks): the smallest sum of squares inside the classes."""
    values, count = np.unique(v, return_counts=True)
    m = len(values)
    k = min(k, m)
    w, s, q = (np.concatenate([[0.0], np.cumsum(a)]) for a in (count, count * values, count * values**2))
    cost = q[1:] - s[1:] ** 2 / w[1:]
    cuts = []
    for _ in range(1, k):
        best, at = np.full(m, np.inf), np.zeros(m, int)
        for j in range(1, m):
            i = np.arange(1, j + 1)  # the last class starts at i
            total = cost[i - 1] + (q[j + 1] - q[i]) - (s[j + 1] - s[i]) ** 2 / (w[j + 1] - w[i])
            p = int(np.argmin(total))
            best[j], at[j] = total[p], i[p]
        cost = best
        cuts.append(at)
    ends, j = [], m - 1
    for at in reversed(cuts):
        j = at[j] - 1
        ends.append(float(values[j]))
    return ends[::-1]


def breaks_of(v, method, k, given):
    """The upper ends of all classes but the last. A value at an end belongs to the lower class."""
    if method == "given":
        return sorted(float(b) for b in given)
    if v.min() == v.max():
        return []
    if method == "equal":
        found = np.linspace(v.min(), v.max(), k + 1)[1:-1]
    elif method == "quantile":
        found = np.quantile(v, np.arange(1, k) / k)
    else:
        found = natural_breaks(v, k)
    return [number(b, 12) for b in np.unique(found) if b < v.max()]


def weights(xy, settings):
    """Binary neighbours without the site itself, as a sparse matrix. Distances in metres."""
    n = len(xy)
    tree = cKDTree(xy)
    if settings["type"] == "neighbours":
        k = int(settings["neighbours"])
        if k >= n:
            raise Refused(f"There are only {n} sites, so a site cannot have {k} neighbours.")
        _, near = tree.query(xy, k + 1)
        rows, cols = [], []
        for i, row in enumerate(near):
            others = row[row != i][:k]
            rows.append(np.full(len(others), i))
            cols.append(others)
        rows, cols = np.concatenate(rows), np.concatenate(cols)
    else:
        reach = float(settings["distance"]) * (1 + 1e-9)
        if tree.count_neighbors(tree, reach) - n > MAX_PAIRS:
            raise Refused("With this distance the sites have too many neighbours. Choose a smaller distance.")
        pairs = tree.query_pairs(reach, output_type="ndarray")
        rows, cols = np.concatenate([pairs[:, 0], pairs[:, 1]]), np.concatenate([pairs[:, 1], pairs[:, 0]])
    return sparse.csr_matrix((np.ones(len(rows)), (rows, cols)), shape=(n, n))


def nearest(xy):
    return cKDTree(xy).query(xy, 2)[0][:, 1]


def suggested_distance(xy):
    """The smallest distance at which every site has a neighbour, rounded up to two digits."""
    far = nearest(xy).max()
    step = 10 ** (np.floor(np.log10(far)) - 1) if far > 0 else 1
    return float(np.ceil(far / step - 1e-9) * step)


def require(v, least, what):
    if len(v) < least:
        raise Refused(f"{what} needs at least {least} sites with results. There are {len(v)}.")
    if np.ptp(v) == 0:
        raise Refused(f"All sites have the same value, so {what[0].lower()}{what[1:]} cannot be calculated.")


def moran(v, w):
    """Global Moran's I with row-standardised weights, z and p under randomisation (Cliff and Ord 1981)."""
    n, k = len(v), np.asarray(w.sum(1)).ravel()
    if k.max() == 0:
        raise Refused("No site has a neighbour within this distance. Choose a larger distance.")
    r = sparse.diags(np.divide(1.0, k, out=np.zeros(n), where=k > 0)) @ w
    z = v - v.mean()
    s0 = r.sum()
    i = n / s0 * (z @ (r @ z)) / (z @ z)
    s1 = 0.5 * (r + r.T).power(2).sum()
    s2 = ((np.asarray(r.sum(1)).ravel() + np.asarray(r.sum(0)).ravel()) ** 2).sum()
    b2 = n * (z**4).sum() / (z @ z) ** 2
    expected = -1 / (n - 1)
    var = ((n * ((n**2 - 3 * n + 3) * s1 - n * s2 + 3 * s0**2) - b2 * ((n**2 - n) * s1 - 2 * n * s2 + 6 * s0**2))
           / ((n - 1) * (n - 2) * (n - 3) * s0**2) - expected**2)
    score = (i - expected) / np.sqrt(var)
    return {"i": number(i), "expected": number(expected), "variance": number(var), "z": number(score), "p": number(2 * stats.norm.sf(abs(score))), "without_neighbours": int((k == 0).sum())}


def distribution(v, xy, settings):
    limit = settings.get("limit")
    q1, q2, q3 = np.quantile(v, [0.25, 0.5, 0.75])
    low, high = q1 - 1.5 * (q3 - q1), q3 + 1.5 * (q3 - q1)
    inside = v[(v >= low) & (v <= high)]
    counts, edges = np.histogram(v, bins=min(20, max(1, len(np.histogram_bin_edges(v, "auto")) - 1)))
    breaks = breaks_of(v, settings["classes"], settings["class_count"], settings.get("breaks"))
    result = {
        "summary": summary(v, limit), "breaks": breaks, "classes": np.digitize(v, breaks, right=True).tolist(),
        "histogram": {"edges": numbers(edges, 12), "counts": counts.tolist(), "bins": np.clip(np.searchsorted(edges, v, "right") - 1, 0, len(counts) - 1).tolist()},
        "box": {"q1": number(q1), "median": number(q2), "q3": number(q3), "low": number(inside.min()), "high": number(inside.max()), "outliers": np.flatnonzero((v < low) | (v > high)).tolist()},
    }
    try:
        require(v, max(4, settings["least"]), "Moran's I")
        used = dict(settings["weights"])
        if used["type"] == "distance" and not used.get("distance"):
            used["distance"] = suggested_distance(xy)
        result["moran"] = {**moran(v, weights(xy, used)), "weights": used}
    except Refused as refused:  # the map and the summary are still right
        result["moran"] = {"refused": str(refused)}
    return result


def _drawn(rng, n, most, times):
    """times x most different numbers below n - 1, the same for every site (as esda does)."""
    return np.array([rng.permutation(n - 1)[:most] for _ in range(times)])


def hotspots(v, xy, settings, seed):
    """Getis-Ord Gi* (Ord and Getis 1995) and local Moran's I (Anselin 1995), p from conditional permutations."""
    require(v, settings["least"], "A hotspot analysis")
    n, times, method = len(v), int(settings["permutations"]), settings["statistic"]
    w = weights(xy, settings["weights"])
    k = np.diff(w.indptr)
    if k.max() == 0:
        raise Refused("No site has a neighbour within this distance. Choose a larger distance.")
    z = (v - v.mean()) / v.std()
    drawn = _drawn(np.random.default_rng(seed), n, int(k.max()), times)
    lag = w @ z
    total = np.empty(n)
    larger = np.empty(n)
    smaller = np.empty(n)
    for i in range(n):
        if i % max(1, n // 20) == 0:
            progress(10 + 85 * i / n)
        picked = drawn[:, : k[i]]
        sums = z[picked + (picked >= i)].sum(1) if k[i] else np.zeros(times)
        tolerance = 1e-9 * max(1, abs(lag[i]))
        larger[i], smaller[i] = (sums >= lag[i] - tolerance).sum(), (sums <= lag[i] + tolerance).sum()
        total[i] = k[i]
    alone = k == 0
    p = np.minimum(1, 2 * (np.minimum(larger, smaller) + 1) / (times + 1))
    p[alone] = np.nan
    if method == "gi":
        size = total + 1
        score = (lag + z) / np.sqrt((n * size - size**2) / (n - 1), where=size < n, out=np.full(n, np.nan))
        # Every permutation keeps the value of the site itself, so its own part is the same on both sides.
        kinds = np.where(score > 0, "hot", "cold")
        index = score
        p_normal = 2 * stats.norm.sf(np.abs(score))
    else:
        mean_lag = np.divide(lag, total, out=np.zeros(n), where=~alone)
        index = (n - 1) / n * z * mean_lag
        kinds = np.select([(z > 0) & (mean_lag > 0), (z <= 0) & (mean_lag <= 0), z > 0], ["high_high", "low_low", "high_low"], "low_high")
        p_normal = None
    index = np.where(alone, np.nan, index)
    corrected = np.full(n, np.nan)
    if (~alone).any():
        corrected[~alone] = stats.false_discovery_control(p[~alone], method="bh")
    alpha = float(settings["significance"])
    before, after = p <= alpha, corrected <= alpha
    chosen = after if settings["fdr"] else before
    return {
        "statistic": method, "index": numbers(index), "p": numbers(p), "p_normal": None if p_normal is None else numbers(np.where(alone, np.nan, p_normal)), "p_corrected": numbers(corrected),
        "neighbours": k.tolist(), "kinds": np.where(chosen, kinds, "none").tolist(), "kinds_before": np.where(before, kinds, "none").tolist(),
        "significant_before": int(before.sum()), "significant_after": int(after.sum()), "without_neighbours": int(alone.sum()),
        "neighbours_mean": number(k.mean(), 4), "smallest_p": number(2 / (times + 1)),
    }
