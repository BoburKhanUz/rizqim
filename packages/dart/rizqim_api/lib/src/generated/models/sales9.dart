// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'sales9.g.dart';

@JsonSerializable()
class Sales9 {
  const Sales9({required this.count, required this.amount});

  factory Sales9.fromJson(Map<String, Object?> json) => _$Sales9FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Sales9ToJson(this);
}
