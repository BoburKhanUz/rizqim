// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings3.dart';
import 'merchants2.dart';
import 'options5.dart';

part 'data247.g.dart';

@JsonSerializable()
class Data247 {
  const Data247({
    required this.settings,
    required this.merchants,
    required this.options,
  });

  factory Data247.fromJson(Map<String, Object?> json) =>
      _$Data247FromJson(json);

  final Settings3 settings;
  final List<Merchants2> merchants;
  final Options5 options;

  Map<String, Object?> toJson() => _$Data247ToJson(this);
}
