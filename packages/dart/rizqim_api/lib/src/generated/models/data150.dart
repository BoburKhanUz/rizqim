// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data150.g.dart';

@JsonSerializable()
class Data150 {
  const Data150({required this.km, required this.fee, required this.reachable});

  factory Data150.fromJson(Map<String, Object?> json) =>
      _$Data150FromJson(json);

  final int km;
  final String fee;
  final bool? reachable;

  Map<String, Object?> toJson() => _$Data150ToJson(this);
}
