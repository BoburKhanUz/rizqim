// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lost.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lost _$LostFromJson(Map<String, dynamic> json) => Lost(
  discount: json['discount'] as String,
  discountReason: json['discount_reason'] as String?,
  waived: (json['waived'] as List<dynamic>)
      .map((e) => Waived.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$LostToJson(Lost instance) => <String, dynamic>{
  'discount': instance.discount,
  'discount_reason': instance.discountReason,
  'waived': instance.waived,
};
