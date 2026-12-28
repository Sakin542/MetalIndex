"""
Writes tests/reference.json with the answers of esda 2.10.0, libpysal 4.15.1 and PyKrige 1.7.3.
They are not needed to run the application. Run it in an environment of its own, and only to make the file again.
"""
import json
import pathlib
import warnings

import esda
import libpysal
import numpy as np
from pykrige.ok import OrdinaryKriging

warnings.simplefilter("ignore")
np.random.seed(20261228)
xy = np.round(np.random.uniform(0, 10000, (60, 2)), 1)
v = np.round(np.exp(np.sin(xy[:, 0] / 2500) + xy[:, 1] / 8000 + np.random.normal(0, 0.25, 60)), 4)
out = {"xy": xy.tolist(), "v": v.tolist()}
for name, w in {"distance": libpysal.weights.DistanceBand(xy, 2500, binary=True, silence_warnings=True), "neighbours": libpysal.weights.KNN(xy, 6)}.items():
    m = esda.Moran(v, w, transformation="r", permutations=0)
    w.transform = "b"
    g = esda.G_Local(v, w, transform="B", star=True, permutations=9999, seed=1)
    w.transform = "r"
    local = esda.Moran_Local(v, w, transformation="r", permutations=9999, seed=1)
    out[name] = {"moran": [m.I, m.EI, m.VI_rand, m.z_rand, m.p_rand], "gi": g.Zs.tolist(), "gi_p": g.p_sim.tolist(), "local": local.Is.tolist(), "local_p": local.p_sim.tolist(), "quadrant": local.q.tolist()}
targets = np.round(np.random.uniform(500, 9500, (25, 2)), 1)
out["targets"] = targets.tolist()
for model in ("spherical", "exponential", "gaussian"):
    given = {"psill": 1.2, "range": 4000.0, "nugget": 0.1}
    k = OrdinaryKriging(xy[:, 0], xy[:, 1], v, variogram_model=model, variogram_parameters=given, enable_statistics=False)
    z, ss = k.execute("points", targets[:, 0], targets[:, 1], backend="loop", n_closest_points=16)
    auto = OrdinaryKriging(xy[:, 0], xy[:, 1], v, variogram_model=model, nlags=12, enable_statistics=False)
    out[model] = {"z": z.data.tolist(), "ss": ss.data.tolist(), "fit": list(map(float, auto.variogram_model_parameters))}
pathlib.Path(__file__).with_name("reference.json").write_text(json.dumps(out))
