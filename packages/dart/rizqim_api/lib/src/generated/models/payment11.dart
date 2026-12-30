// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'qr2.dart';

part 'payment11.g.dart';

@JsonSerializable()
class Payment11 {
  const Payment11({this.method, this.tendered, this.change, this.qr});

  factory Payment11.fromJson(Map<String, Object?> json) =>
      _$Payment11FromJson(json);

  final String? method;
  final String? tendered;
  final String? change;
  final Qr2? qr;

  Map<String, Object?> toJson() => _$Payment11ToJson(this);
}
