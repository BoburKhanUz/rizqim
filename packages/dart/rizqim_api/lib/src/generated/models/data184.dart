// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'tills.dart';

part 'data184.g.dart';

@JsonSerializable()
class Data184 {
  const Data184({
    required this.driver,
    required this.tin,
    required this.tinSet,
    required this.tills,
  });

  factory Data184.fromJson(Map<String, Object?> json) =>
      _$Data184FromJson(json);

  final String? driver;
  final String? tin;
  @JsonKey(name: 'tin_set')
  final bool tinSet;
  final List<Tills> tills;

  Map<String, Object?> toJson() => _$Data184ToJson(this);
}
