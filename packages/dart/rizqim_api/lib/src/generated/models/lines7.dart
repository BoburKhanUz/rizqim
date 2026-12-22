// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'statement_line.dart';

part 'lines7.g.dart';

@JsonSerializable()
class Lines7 {
  const Lines7({
    required this.key,
    required this.label,
    required this.amount,
    required this.count,
  });

  factory Lines7.fromJson(Map<String, Object?> json) => _$Lines7FromJson(json);

  final StatementLine key;
  final String label;
  final String amount;
  final int count;

  Map<String, Object?> toJson() => _$Lines7ToJson(this);
}
