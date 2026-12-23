// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'qr.dart';

part 'data323.g.dart';

@JsonSerializable()
class Data323 {
  const Data323({required this.qr});

  factory Data323.fromJson(Map<String, Object?> json) =>
      _$Data323FromJson(json);

  final Qr qr;

  Map<String, Object?> toJson() => _$Data323ToJson(this);
}
