// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data19.g.dart';

@JsonSerializable()
class Data19 {
  const Data19({required this.address, required this.lat, required this.lng});

  factory Data19.fromJson(Map<String, Object?> json) => _$Data19FromJson(json);

  final String address;
  final num lat;
  final num lng;

  Map<String, Object?> toJson() => _$Data19ToJson(this);
}
