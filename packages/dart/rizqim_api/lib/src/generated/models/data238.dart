// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings2.dart';
import 'merchants.dart';
import 'options4.dart';

part 'data238.g.dart';

@JsonSerializable()
class Data238 {
  const Data238({
    required this.settings,
    required this.merchants,
    required this.options,
  });

  factory Data238.fromJson(Map<String, Object?> json) =>
      _$Data238FromJson(json);

  final Settings2 settings;
  final List<Merchants> merchants;
  final Options4 options;

  Map<String, Object?> toJson() => _$Data238ToJson(this);
}
