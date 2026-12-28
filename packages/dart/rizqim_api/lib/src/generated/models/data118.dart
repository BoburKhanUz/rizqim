// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'rates2.dart';

part 'data118.g.dart';

@JsonSerializable()
class Data118 {
  const Data118({required this.rates, required this.channels});

  factory Data118.fromJson(Map<String, Object?> json) =>
      _$Data118FromJson(json);

  final List<Rates2> rates;
  final List<dynamic> channels;

  Map<String, Object?> toJson() => _$Data118ToJson(this);
}
