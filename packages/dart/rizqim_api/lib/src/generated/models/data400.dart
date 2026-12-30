// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'booking.dart';
import 'order10.dart';

part 'data400.g.dart';

@JsonSerializable()
class Data400 {
  const Data400({required this.booking, required this.order});

  factory Data400.fromJson(Map<String, Object?> json) =>
      _$Data400FromJson(json);

  final Booking booking;
  final Order10 order;

  Map<String, Object?> toJson() => _$Data400ToJson(this);
}
