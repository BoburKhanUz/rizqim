// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'histogram.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Histogram _$HistogramFromJson(Map<String, dynamic> json) => Histogram(
  bucket: CustomerOrdersBucket.fromJson(json['bucket'] as String),
  customers: (json['customers'] as num).toInt(),
);

Map<String, dynamic> _$HistogramToJson(Histogram instance) => <String, dynamic>{
  'bucket': instance.bucket,
  'customers': instance.customers,
};
