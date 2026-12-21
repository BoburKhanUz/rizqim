// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'statement_line.dart';

part 'lines2.g.dart';

@JsonSerializable()
class Lines2 {
  const Lines2({
    required this.key,
    required this.label,
    required this.amount,
    required this.count,
  });

  factory Lines2.fromJson(Map<String, Object?> json) => _$Lines2FromJson(json);

  final StatementLine key;
  final String label;
  final String amount;
  final int count;

  Map<String, Object?> toJson() => _$Lines2ToJson(this);
}
