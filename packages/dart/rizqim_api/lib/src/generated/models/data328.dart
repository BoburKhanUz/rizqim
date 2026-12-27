// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'qr.dart';

part 'data328.g.dart';

@JsonSerializable()
class Data328 {
  const Data328({required this.qr});

  factory Data328.fromJson(Map<String, Object?> json) =>
      _$Data328FromJson(json);

  final Qr qr;

  Map<String, Object?> toJson() => _$Data328ToJson(this);
}
