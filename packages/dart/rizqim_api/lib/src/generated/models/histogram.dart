// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'customer_orders_bucket.dart';

part 'histogram.g.dart';

@JsonSerializable()
class Histogram {
  const Histogram({required this.bucket, required this.customers});

  factory Histogram.fromJson(Map<String, Object?> json) =>
      _$HistogramFromJson(json);

  final CustomerOrdersBucket bucket;
  final int customers;

  Map<String, Object?> toJson() => _$HistogramToJson(this);
}
