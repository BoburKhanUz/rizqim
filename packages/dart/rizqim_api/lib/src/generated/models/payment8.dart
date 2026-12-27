// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'qr2.dart';

part 'payment8.g.dart';

@JsonSerializable()
class Payment8 {
  const Payment8({this.method, this.tendered, this.change, this.qr});

  factory Payment8.fromJson(Map<String, Object?> json) =>
      _$Payment8FromJson(json);

  final String? method;
  final String? tendered;
  final String? change;
  final Qr2? qr;

  Map<String, Object?> toJson() => _$Payment8ToJson(this);
}
