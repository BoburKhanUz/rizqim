// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'totals2.g.dart';

@JsonSerializable()
class Totals2 {
  const Totals2({
    required this.operations,
    required this.applied,
    required this.conflict,
    required this.rejected,
    required this.duplicate,
    required this.skipped,
    required this.pending,
    required this.renumbered,
  });

  factory Totals2.fromJson(Map<String, Object?> json) =>
      _$Totals2FromJson(json);

  final int operations;
  final int applied;
  final int conflict;
  final int rejected;
  final int duplicate;
  final int skipped;
  final int pending;
  final int renumbered;

  Map<String, Object?> toJson() => _$Totals2ToJson(this);
}
