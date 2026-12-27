// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data50.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data50 _$Data50FromJson(Map<String, dynamic> json) => Data50(
  branchId: (json['branch_id'] as num).toInt(),
  businessDay: BusinessDay.fromJson(
    json['business_day'] as Map<String, dynamic>,
  ),
  days: (json['days'] as List<dynamic>)
      .map((e) => Days2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data50ToJson(Data50 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'business_day': instance.businessDay,
  'days': instance.days,
};
