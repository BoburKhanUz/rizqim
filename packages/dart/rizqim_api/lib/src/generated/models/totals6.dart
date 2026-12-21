// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'totals6.g.dart';

@JsonSerializable()
class Totals6 {
  const Totals6({
    required this.received,
    required this.refunded,
    required this.bills,
  });

  factory Totals6.fromJson(Map<String, Object?> json) =>
      _$Totals6FromJson(json);

  final String received;
  final String refunded;
  final int bills;

  Map<String, Object?> toJson() => _$Totals6ToJson(this);
}
