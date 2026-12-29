// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items17.dart';

part 'earlier.g.dart';

@JsonSerializable()
class Earlier {
  const Earlier({
    required this.count,
    required this.amount,
    required this.items,
  });

  factory Earlier.fromJson(Map<String, Object?> json) =>
      _$EarlierFromJson(json);

  final int count;
  final String amount;
  final List<Items17> items;

  Map<String, Object?> toJson() => _$EarlierToJson(this);
}
