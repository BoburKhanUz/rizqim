// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'qr4.dart';

part 'data499.g.dart';

@JsonSerializable()
class Data499 {
  const Data499({required this.qr});

  factory Data499.fromJson(Map<String, Object?> json) =>
      _$Data499FromJson(json);

  final Qr4 qr;

  Map<String, Object?> toJson() => _$Data499ToJson(this);
}
