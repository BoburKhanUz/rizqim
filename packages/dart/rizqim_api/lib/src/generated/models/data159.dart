// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data159.g.dart';

@JsonSerializable()
class Data159 {
  const Data159({required this.km, required this.fee, required this.reachable});

  factory Data159.fromJson(Map<String, Object?> json) =>
      _$Data159FromJson(json);

  final int km;
  final String fee;
  final bool? reachable;

  Map<String, Object?> toJson() => _$Data159ToJson(this);
}
