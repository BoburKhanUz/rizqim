// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings2.dart';
import 'merchants.dart';
import 'options4.dart';

part 'data226.g.dart';

@JsonSerializable()
class Data226 {
  const Data226({
    required this.settings,
    required this.merchants,
    required this.options,
  });

  factory Data226.fromJson(Map<String, Object?> json) =>
      _$Data226FromJson(json);

  final Settings2 settings;
  final List<Merchants> merchants;
  final Options4 options;

  Map<String, Object?> toJson() => _$Data226ToJson(this);
}
