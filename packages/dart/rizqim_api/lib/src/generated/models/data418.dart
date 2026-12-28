// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'preparing.dart';
import 'ready.dart';

part 'data418.g.dart';

@JsonSerializable()
class Data418 {
  const Data418({
    required this.businessDate,
    required this.preparing,
    required this.ready,
  });

  factory Data418.fromJson(Map<String, Object?> json) =>
      _$Data418FromJson(json);

  @JsonKey(name: 'business_date')
  final String businessDate;
  final List<Preparing> preparing;
  final List<Ready> ready;

  Map<String, Object?> toJson() => _$Data418ToJson(this);
}
