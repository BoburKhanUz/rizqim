// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bookings.dart';

part 'data308.g.dart';

@JsonSerializable()
class Data308 {
  const Data308({required this.bookings});

  factory Data308.fromJson(Map<String, Object?> json) =>
      _$Data308FromJson(json);

  final List<Bookings> bookings;

  Map<String, Object?> toJson() => _$Data308ToJson(this);
}
