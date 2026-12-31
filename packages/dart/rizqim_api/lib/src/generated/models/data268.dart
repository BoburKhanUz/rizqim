// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settings4.dart';
import 'merchants2.dart';
import 'options5.dart';

part 'data268.g.dart';

@JsonSerializable()
class Data268 {
  const Data268({
    required this.settings,
    required this.merchants,
    required this.options,
  });

  factory Data268.fromJson(Map<String, Object?> json) =>
      _$Data268FromJson(json);

  final Settings4 settings;
  final List<Merchants2> merchants;
  final Options5 options;

  Map<String, Object?> toJson() => _$Data268ToJson(this);
}
