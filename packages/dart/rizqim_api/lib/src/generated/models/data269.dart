// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'qr.dart';

part 'data269.g.dart';

@JsonSerializable()
class Data269 {
  const Data269({required this.qr});

  factory Data269.fromJson(Map<String, Object?> json) =>
      _$Data269FromJson(json);

  final Qr qr;

  Map<String, Object?> toJson() => _$Data269ToJson(this);
}
