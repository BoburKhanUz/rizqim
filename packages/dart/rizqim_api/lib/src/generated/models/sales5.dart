// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'sales5.g.dart';

@JsonSerializable()
class Sales5 {
  const Sales5({required this.count, required this.amount});

  factory Sales5.fromJson(Map<String, Object?> json) => _$Sales5FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Sales5ToJson(this);
}
