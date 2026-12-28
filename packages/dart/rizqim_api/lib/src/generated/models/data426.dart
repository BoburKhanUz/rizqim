// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'preparing.dart';
import 'ready.dart';

part 'data426.g.dart';

@JsonSerializable()
class Data426 {
  const Data426({
    required this.businessDate,
    required this.preparing,
    required this.ready,
  });

  factory Data426.fromJson(Map<String, Object?> json) =>
      _$Data426FromJson(json);

  @JsonKey(name: 'business_date')
  final String businessDate;
  final List<Preparing> preparing;
  final List<Ready> ready;

  Map<String, Object?> toJson() => _$Data426ToJson(this);
}
