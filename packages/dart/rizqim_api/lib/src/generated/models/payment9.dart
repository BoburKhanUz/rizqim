// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'qr3.dart';

part 'payment9.g.dart';

@JsonSerializable()
class Payment9 {
  const Payment9({
    required this.method,
    required this.tendered,
    required this.change,
    required this.qr,
  });

  factory Payment9.fromJson(Map<String, Object?> json) =>
      _$Payment9FromJson(json);

  final String? method;
  final String? tendered;
  final String? change;
  final Qr3? qr;

  Map<String, Object?> toJson() => _$Payment9ToJson(this);
}
