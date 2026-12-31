// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings3.dart';
import 'merchants.dart';
import 'options4.dart';

part 'data267.g.dart';

@JsonSerializable()
class Data267 {
  const Data267({
    required this.settings,
    required this.merchants,
    required this.options,
  });

  factory Data267.fromJson(Map<String, Object?> json) =>
      _$Data267FromJson(json);

  final Settings3 settings;
  final List<Merchants> merchants;
  final Options4 options;

  Map<String, Object?> toJson() => _$Data267ToJson(this);
}
