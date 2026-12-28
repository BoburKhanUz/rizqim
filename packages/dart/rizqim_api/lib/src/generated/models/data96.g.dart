// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data96.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data96 _$Data96FromJson(Map<String, dynamic> json) => Data96(
  branchId: (json['branch_id'] as num).toInt(),
  businessDay: BusinessDay.fromJson(
    json['business_day'] as Map<String, dynamic>,
  ),
  days: (json['days'] as List<dynamic>)
      .map((e) => Days3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data96ToJson(Data96 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'business_day': instance.businessDay,
  'days': instance.days,
};
