// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'qr.dart';

part 'data412.g.dart';

@JsonSerializable()
class Data412 {
  const Data412({required this.qr});

  factory Data412.fromJson(Map<String, Object?> json) =>
      _$Data412FromJson(json);

  final Qr qr;

  Map<String, Object?> toJson() => _$Data412ToJson(this);
}
