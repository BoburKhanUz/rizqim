// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data86.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data86 _$Data86FromJson(Map<String, dynamic> json) => Data86(
  branchId: (json['branch_id'] as num).toInt(),
  businessDay: BusinessDay.fromJson(
    json['business_day'] as Map<String, dynamic>,
  ),
  days: (json['days'] as List<dynamic>)
      .map((e) => Days2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data86ToJson(Data86 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'business_day': instance.businessDay,
  'days': instance.days,
};
