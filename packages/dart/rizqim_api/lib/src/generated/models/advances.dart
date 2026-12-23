// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'rows12.dart';

part 'advances.g.dart';

@JsonSerializable()
class Advances {
  const Advances({
    required this.total,
    required this.applied,
    required this.rows,
  });

  factory Advances.fromJson(Map<String, Object?> json) =>
      _$AdvancesFromJson(json);

  final String total;
  final String applied;
  final List<Rows12> rows;

  Map<String, Object?> toJson() => _$AdvancesToJson(this);
}
