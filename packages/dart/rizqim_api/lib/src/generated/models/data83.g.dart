// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data83.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data83 _$Data83FromJson(Map<String, dynamic> json) => Data83(
  branchId: (json['branch_id'] as num).toInt(),
  businessDay: BusinessDay.fromJson(
    json['business_day'] as Map<String, dynamic>,
  ),
  days: (json['days'] as List<dynamic>)
      .map((e) => Days2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data83ToJson(Data83 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'business_day': instance.businessDay,
  'days': instance.days,
};
