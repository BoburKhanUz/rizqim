// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'qr3.dart';

part 'payment12.g.dart';

@JsonSerializable()
class Payment12 {
  const Payment12({
    required this.method,
    required this.tendered,
    required this.change,
    required this.qr,
  });

  factory Payment12.fromJson(Map<String, Object?> json) =>
      _$Payment12FromJson(json);

  final String? method;
  final String? tendered;
  final String? change;
  final Qr3? qr;

  Map<String, Object?> toJson() => _$Payment12ToJson(this);
}
