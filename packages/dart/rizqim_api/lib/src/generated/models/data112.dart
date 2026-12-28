// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'rates.dart';

part 'data112.g.dart';

@JsonSerializable()
class Data112 {
  const Data112({required this.rates, required this.channels});

  factory Data112.fromJson(Map<String, Object?> json) =>
      _$Data112FromJson(json);

  final List<Rates> rates;
  final List<dynamic> channels;

  Map<String, Object?> toJson() => _$Data112ToJson(this);
}
