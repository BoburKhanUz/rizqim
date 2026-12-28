// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings3.dart';
import 'merchants2.dart';
import 'options5.dart';

part 'data241.g.dart';

@JsonSerializable()
class Data241 {
  const Data241({
    required this.settings,
    required this.merchants,
    required this.options,
  });

  factory Data241.fromJson(Map<String, Object?> json) =>
      _$Data241FromJson(json);

  final Settings3 settings;
  final List<Merchants2> merchants;
  final Options5 options;

  Map<String, Object?> toJson() => _$Data241ToJson(this);
}
