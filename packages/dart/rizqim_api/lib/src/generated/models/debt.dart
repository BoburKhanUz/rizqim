// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines2.dart';

part 'debt.g.dart';

@JsonSerializable()
class Debt {
  const Debt({
    required this.opening,
    required this.closing,
    required this.movement,
    required this.rowsCount,
    required this.lines,
  });

  factory Debt.fromJson(Map<String, Object?> json) => _$DebtFromJson(json);

  final String opening;
  final String closing;
  final String movement;
  @JsonKey(name: 'rows_count')
  final int rowsCount;
  final List<Lines2> lines;

  Map<String, Object?> toJson() => _$DebtToJson(this);
}
