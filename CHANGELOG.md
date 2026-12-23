# Changelog

All notable changes to Genie HD Image will be documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.0] - 2026-12-23

### Added

- Added the `HDImage` multi-resolution pyramid generator.
- Added independent tile width and height configuration.
- Added configurable top, right, bottom, and left overlap.
- Added JPEG tile generation through `genie/image`, with a default quality of 80.
- Added pyramid metadata generation.
- Added tests for pyramid output, metadata, configuration, and validation.