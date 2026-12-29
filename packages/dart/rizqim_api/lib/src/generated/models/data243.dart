// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings2.dart';
import 'merchants.dart';
import 'options4.dart';

part 'data243.g.dart';

@JsonSerializable()
class Data243 {
  const Data243({
    required this.settings,
    required this.merchants,
    required this.options,
  });

  factory Data243.fromJson(Map<String, Object?> json) =>
      _$Data243FromJson(json);

  final Settings2 settings;
  final List<Merchants> merchants;
  final Options4 options;

  Map<String, Object?> toJson() => _$Data243ToJson(this);
}
