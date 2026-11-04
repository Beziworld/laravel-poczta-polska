# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- e-Nadawca WebAPI client: clearEnvelope, addShipment (up to 500 shipments), clearEnvelopeByGuids, getPrintForParcel,
  sendEnvelope, getEnvelopeStatus, getEnvelopeContentShort/Full, getOutboxBook, buffers, posting offices, points,
  contract cards, GUIDs, insurance levels and a generic `call()`.
- Typed shipments: Pocztex 2.0 Kurier and Na Dziś (multi-parcel, pickup point, delivery hour), Pocztex Kurier 48,
  Paczka Pocztowa and registered letters, with cash on delivery, insurance and declared value.
- Tracking client for the "Śledzenie przesyłek" web service with WS-Security, single and batch queries, typed events
  and the published event-to-state mapping.
- Multiple accounts through named connections and runtime credentials.
